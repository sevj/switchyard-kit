<?php

declare(strict_types=1);

namespace Switchyard\Kit\Controller;

use Switchyard\Kit\Mcp\Token\AccessTokens;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\DisplayTimezone;
use Switchyard\Kit\User\SessionLocalePreference;
use Switchyard\Kit\User\User;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserRuleException;
use Switchyard\Kit\User\UserStore;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The suite's user screens (suite admins) and My account (every user).
 *
 * @internal
 */
final readonly class UserPages
{
    public const int PER_PAGE = 20;

    /**
     * @param iterable<ProductInterface> $products
     */
    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private AuthorizationCheckerInterface $authorization,
        private TokenStorageInterface $tokens,
        private FormGuard $guard,
        private UserStore $store,
        private UserManager $users,
        private iterable $products,
        private ?AccessTokens $accessTokens = null,
        private ?DisplayTimezone $timezone = null,
    ) {
    }

    public function list(Request $request): Response
    {
        $this->denyUnlessAdmin();
        $query = trim((string) $request->query->get('q', ''));
        $total = $this->store->count($query);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $request->query->getInt('page', 1)), $pages);

        return $this->render('@SwitchyardKit/users/index.html.twig', [
            'users' => $this->store->search($query, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'total' => $total,
            'all' => '' === $query ? $total : $this->store->count(),
            'query' => $query,
            'page' => $page,
            'pages' => $pages,
            'current_id' => $this->currentUser()?->id,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->denyUnlessAdmin();
        $values = ['email' => '', 'display_name' => '', 'enabled' => true, 'suite_admin' => false, 'access' => []];
        $error = null;

        if ($request->isMethod('POST')) {
            $this->guard->check($request, 'user.save', 'new');
            $values = $this->formValues($request) + ['email' => trim((string) $request->request->get('email', ''))];

            try {
                $this->users->create($values['email'], (string) $request->request->get('password', ''), $values['display_name'], $values['suite_admin'], $this->access($values['access']), $values['enabled']);
                $this->flash($request, 'success', 'user.flash.created');

                return $this->redirect('switchyard_users');
            } catch (UserRuleException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('@SwitchyardKit/users/form.html.twig', ['user' => null, 'values' => $values, 'error' => $error]);
    }

    public function edit(Request $request, int $id): Response
    {
        $this->denyUnlessAdmin();
        $user = $this->find($id);
        $values = [
            'email' => $user->email,
            'display_name' => (string) $user->displayName,
            'enabled' => $user->enabled,
            'suite_admin' => $user->suiteAdmin,
            'access' => array_map(static fn (AccessLevel $level): string => $level->value, $user->access),
        ];
        $error = null;

        if ($request->isMethod('POST') && 'token_revoke' === $request->request->get('_form') && null !== $this->accessTokens) {
            $this->guard->check($request, 'token.revoke', (string) $id);
            $admin = $this->currentUser() ?? throw new AccessDeniedException('Revoking a token needs a user of the suite.');
            $this->accessTokens->revoke($admin, (string) $request->request->get('token', ''));
            $this->flash($request, 'success', 'token.flash.revoked');

            return new RedirectResponse($this->urls->generate('switchyard_user', ['id' => $id]));
        }

        if ($request->isMethod('POST')) {
            $this->guard->check($request, 'user.save', (string) $id);
            $values = $this->formValues($request) + ['email' => $user->email];

            try {
                if ($user->id === $this->currentUser()?->id && !$values['enabled']) {
                    throw new UserRuleException('user.error.self');
                }

                $this->users->update($user, $values['display_name'], $values['suite_admin'], $this->access($values['access']), $values['enabled'], (string) $request->request->get('password', ''));
                $this->flash($request, 'success', 'user.flash.updated');

                return $this->redirect('switchyard_users');
            } catch (UserRuleException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('@SwitchyardKit/users/form.html.twig', ['user' => $user, 'values' => $values, 'error' => $error, 'tokens' => $this->accessTokens?->of($user)]);
    }

    public function toggle(Request $request, int $id): Response
    {
        $this->denyUnlessAdmin();
        $user = $this->find($id);
        $this->guard->check($request, 'user.toggle', (string) $id);

        try {
            if ($user->id === $this->currentUser()?->id) {
                throw new UserRuleException('user.error.self');
            }

            $this->users->update($user, $user->displayName, $user->suiteAdmin, $user->access, !$user->enabled);
            $this->flash($request, 'success', $user->enabled ? 'user.flash.disabled' : 'user.flash.enabled');
        } catch (UserRuleException $exception) {
            $this->flash($request, 'error', $exception->getMessage());
        }

        return $this->redirect('switchyard_users');
    }

    public function delete(Request $request, int $id): Response
    {
        $this->denyUnlessAdmin();
        $user = $this->find($id);
        $error = null;

        if ($request->isMethod('POST')) {
            $this->guard->check($request, 'user.delete', (string) $id);

            try {
                if ($user->id === $this->currentUser()?->id) {
                    throw new UserRuleException('user.error.self');
                }

                if (mb_strtolower(trim((string) $request->request->get('confirm', ''))) !== $user->email) {
                    throw new UserRuleException('user.error.confirm');
                }

                $this->users->delete($user);
                $this->accessTokens?->revokeAllOf($id);
                $this->flash($request, 'success', 'user.flash.deleted');

                return $this->redirect('switchyard_users');
            } catch (UserRuleException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('@SwitchyardKit/users/delete.html.twig', ['user' => $user, 'error' => $error]);
    }

    public function account(Request $request): Response
    {
        $user = $this->currentUser() ?? throw new AccessDeniedException('My account needs a user of the suite.');
        $error = null;
        $form = null;
        $newToken = null;

        if ($request->isMethod('POST')) {
            $form = (string) $request->request->get('_form', '');

            try {
                if (null !== $this->accessTokens && \in_array($form, ['token_create', 'token_revoke'], true)) {
                    $this->guard->check($request, 'account.token');
                    if ('token_revoke' === $form) {
                        $this->accessTokens->revoke($user, (string) $request->request->get('token', ''));
                        $this->flash($request, 'success', 'token.flash.revoked');

                        return $this->redirect('switchyard_account');
                    }
                    // Shown once, in this response: never kept in the session nor carried by a redirect.
                    [, $newToken] = $this->accessTokens->create($user, (string) $request->request->get('name', ''), $request->request->getInt('days', AccessTokens::DEFAULT_DAYS));
                } elseif ('profile' === $form) {
                    $this->guard->check($request, 'account.profile');
                    $locale = (string) $request->request->get('locale', '');
                    $user = $this->users->updateProfile($user, (string) $request->request->get('display_name', ''), '' === $locale ? null : $locale);
                    $timezone = (string) $request->request->get('timezone', '');
                    $user = $this->users->updateTimezone($user, '' === $timezone ? null : $timezone);
                    SessionLocalePreference::keep($request, $user->locale);
                    $this->flash($request, 'success', 'account.flash.profile');

                    return $this->redirect('switchyard_account');
                } else {
                    $this->guard->check($request, 'account.password');
                    $this->users->changePassword($user, (string) $request->request->get('current_password', ''), (string) $request->request->get('new_password', ''));
                    $this->flash($request, 'success', 'account.flash.password');

                    return $this->redirect('switchyard_account');
                }
            } catch (UserRuleException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('@SwitchyardKit/account.html.twig', [
            'user' => $user,
            'error' => $error,
            'form' => $form,
            'tokens' => $this->accessTokens?->of($user),
            'new_token' => $newToken,
            'token_days' => AccessTokens::DEFAULT_DAYS,
            'token_max_days' => AccessTokens::MAX_DAYS,
            'timezones' => DisplayTimezone::choices(),
            'default_timezone' => $this->timezone?->default(),
        ]);
    }

    private function denyUnlessAdmin(): void
    {
        if (!$this->authorization->isGranted(User::SUITE_ADMIN)) {
            throw new AccessDeniedException('The users of the suite are managed by suite admins.');
        }
    }

    private function currentUser(): ?User
    {
        $user = $this->tokens->getToken()?->getUser();

        return $user instanceof User && null !== $user->id ? $this->store->find($user->id) : null;
    }

    private function find(int $id): User
    {
        return $this->store->find($id) ?? throw new NotFoundHttpException(\sprintf('No user %d.', $id));
    }

    /**
     * @return array{display_name: string, enabled: bool, suite_admin: bool, access: array<string, string>}
     */
    private function formValues(Request $request): array
    {
        $access = [];
        $posted = $request->request->all('access');

        foreach ($this->productIds() as $product) {
            $level = $posted[$product] ?? '';

            if (\is_string($level) && null !== AccessLevel::tryFrom($level)) {
                $access[$product] = $level;
            }
        }

        return [
            'display_name' => trim((string) $request->request->get('display_name', '')),
            'enabled' => $request->request->has('enabled'),
            'suite_admin' => $request->request->has('suite_admin'),
            'access' => $access,
        ];
    }

    /**
     * @param array<string, string> $levels
     *
     * @return array<string, AccessLevel>
     */
    private function access(array $levels): array
    {
        return array_map(static fn (string $level): AccessLevel => AccessLevel::from($level), $levels);
    }

    /**
     * @return list<string>
     */
    private function productIds(): array
    {
        $ids = [];

        foreach ($this->products as $product) {
            $ids[] = $product->id();
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function render(string $template, array $parameters): Response
    {
        $products = [];

        foreach ($this->products as $product) {
            $products[] = ['id' => $product->id(), 'name' => $product->name()];
        }

        return new Response($this->twig->render($template, $parameters + ['products' => $products, 'levels' => AccessLevel::cases()]));
    }

    private function redirect(string $route): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route));
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;

        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
