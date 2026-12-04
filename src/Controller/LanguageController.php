<?php

declare(strict_types=1);

namespace Switchyard\Kit\Controller;

use Switchyard\Kit\Shell\ShellBuilder;
use Switchyard\Kit\User\CookieLocalePreference;
use Switchyard\Kit\User\SessionLocalePreference;
use Switchyard\Kit\User\User;
use Switchyard\Kit\User\UserManager;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The language buttons of the user menu: keeps the choice, then goes back to the page it was made on.
 *
 * @internal
 */
final readonly class LanguageController
{
    /**
     * @param ?UserManager $users null when the host signs its own users in
     */
    public function __construct(
        private FormGuard $guard,
        private ShellBuilder $shell,
        private ?TokenStorageInterface $tokens = null,
        private ?UserManager $users = null,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        // Read first: a lazy firewall only starts the session now, and the form's token is tied to it.
        $user = $this->tokens?->getToken()?->getUser();
        $this->guard->check($request, 'language');

        $locale = $request->request->getString('locale');
        if ('' !== $locale && !\in_array($locale, UserManager::LOCALES, true)) {
            throw new BadRequestHttpException('Unknown language.');
        }
        $locale = '' === $locale ? null : $locale;
        $response = new RedirectResponse($this->target($request), RedirectResponse::HTTP_SEE_OTHER);

        if (null === $this->users) {
            $response->headers->setCookie(CookieLocalePreference::cookie($request, $locale));

            return $response;
        }
        if ($user instanceof User) {
            $this->users->updateProfile($user, $user->displayName, $locale);
        }
        SessionLocalePreference::keep($request, $locale);

        return $response;
    }

    /**
     * The page of this host the form was on: never another site.
     */
    private function target(Request $request): string
    {
        $target = $request->request->getString('target');

        return 1 === preg_match('#^/(?![/\\\\])[^\x00-\x20\\\\]*$#', $target) ? $target : $this->shell->homeUrl();
    }
}
