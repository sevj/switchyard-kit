<?php

declare(strict_types=1);

namespace Switchyard\Kit\Controller;

use Switchyard\Kit\Link\YardView;
use Switchyard\Kit\Partner\PartnerDirectory;
use Switchyard\Kit\Partner\PartnerIdentity;
use Switchyard\Kit\Partner\PartnerStore;
use Switchyard\Kit\User\User;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The suite's partner pages: who each partner is, and what every product knows about it.
 *
 * @internal
 */
final readonly class PartnerPages
{
    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private PartnerDirectory $partners,
        private FormGuard $guard,
        private ?AuthorizationCheckerInterface $authorization = null,
        private ?TokenStorageInterface $tokens = null,
        private ?YardView $yard = null,
    ) {
    }

    public function list(): Response
    {
        $rows = [];
        foreach ($this->partners->keys() as $key) {
            $sections = $this->partners->sections($key);
            $rows[] = ['identity' => $this->partners->identity($key), 'sections' => $sections, 'tone' => PartnerDirectory::tone($sections)];
        }
        usort($rows, static fn (array $a, array $b): int => [self::rank($b['tone']), $a['identity']->name] <=> [self::rank($a['tone']), $b['identity']->name]);

        return new Response($this->twig->render('@SwitchyardKit/partners/index.html.twig', [
            'rows' => $rows,
            'can_create' => $this->partners->editable() && $this->isAdmin(),
        ]));
    }

    public function show(string $key, Request $request): Response
    {
        if (!$this->partners->has($key)) {
            throw new NotFoundHttpException(\sprintf('No partner "%s".', $key));
        }
        $sections = $this->partners->sections($key);

        return new Response($this->twig->render('@SwitchyardKit/partners/show.html.twig', [
            'partner' => $this->partners->identity($key),
            'sections' => $sections,
            'tone' => PartnerDirectory::tone($sections),
            'can_edit' => $this->partners->editable() && $this->canEdit($key),
            'saved' => $request->query->getBoolean('saved'),
            'yard' => $this->yard?->partner($key),
        ]));
    }

    public function create(Request $request): Response
    {
        return $this->edit('new', $request);
    }

    public function edit(string $key, Request $request): Response
    {
        $creating = 'new' === $key;
        if ($creating) {
            if (!$this->partners->editable() || !$this->isAdmin()) {
                throw new AccessDeniedException('Creating a partner needs the suite admin.');
            }
        } elseif (!$this->partners->has($key)) {
            throw new NotFoundHttpException(\sprintf('No partner "%s".', $key));
        } elseif (!$this->partners->editable() || !$this->canEdit($key)) {
            throw new AccessDeniedException('Editing this partner needs the suite admin or the operator level on a product that knows it.');
        }

        $identity = $creating ? new PartnerIdentity('', '') : $this->partners->identity($key);
        $values = self::values($identity);
        $errors = [];

        if ($request->isMethod('POST')) {
            $this->guard->check($request, 'partner.save', $key);
            $values = self::read($request);
            if ($creating) {
                $values['key'] = strtolower(trim($request->request->getString('key')));
                if (!PartnerDirectory::valid($values['key'])) {
                    $errors['key'] = 'partner.error.key';
                } elseif ($this->partners->has($values['key'])) {
                    $errors['key'] = 'partner.error.taken';
                }
            }
            foreach (array_keys($request->request->all('reset')) as $field) {
                if (\in_array($field, PartnerIdentity::FIELDS, true)) {
                    $values['reset'][] = $field;
                }
            }

            if ([] === $errors) {
                $target = $creating ? $values['key'] : $key;
                $fields = [];
                foreach (PartnerIdentity::FIELDS as $field) {
                    $value = \in_array($field, $values['reset'], true) ? null : self::stored($field, $values);
                    $fields[$field] = $value === self::stored($field, self::values($identity)) && !$identity->isEdited($field) ? null : $value;
                }
                if ($creating && null === $fields['name']) {
                    $fields['name'] = $target;
                }
                $this->partners->save($target, $fields, $this->tokens?->getToken()?->getUserIdentifier());

                return new RedirectResponse($this->urls->generate('switchyard_partner', ['key' => $target, 'saved' => 1]), 303);
            }
        }

        return new Response($this->twig->render('@SwitchyardKit/partners/form.html.twig', [
            'partner' => $creating ? null : $identity,
            'key' => $key,
            'values' => $values,
            'errors' => $errors,
        ]), [] === $errors ? 200 : 422);
    }

    private function canEdit(string $key): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        \assert(null !== $this->authorization);
        foreach ($this->partners->productsOf($key) as $product) {
            if ($this->authorization->isGranted('ROLE_'.strtoupper($product).'_OPERATOR')) {
                return true;
            }
        }

        return false;
    }

    private function isAdmin(): bool
    {
        return null === $this->authorization || $this->authorization->isGranted(User::SUITE_ADMIN);
    }

    /**
     * @return array{key: string, name: string, owner: string, notes: string, contacts: string, links: string, reset: list<string>}
     */
    private static function values(PartnerIdentity $identity): array
    {
        return [
            'key' => $identity->key,
            'name' => $identity->key === $identity->name && !$identity->isEdited('name') ? '' : $identity->name,
            'owner' => $identity->owner ?? '',
            'notes' => $identity->notes ?? '',
            'contacts' => implode("\n", array_map(static fn (array $contact): string => rtrim(implode(' | ', [$contact['name'], $contact['email'], $contact['phone'], $contact['role']]), ' |'), $identity->contacts)),
            'links' => implode("\n", array_map(static fn (string $label, string $url): string => $label.' | '.$url, array_keys($identity->links), $identity->links)),
            'reset' => [],
        ];
    }

    /**
     * @return array{key: string, name: string, owner: string, notes: string, contacts: string, links: string, reset: list<string>}
     */
    private static function read(Request $request): array
    {
        return [
            'key' => '',
            'name' => trim($request->request->getString('name')),
            'owner' => trim($request->request->getString('owner')),
            'notes' => trim($request->request->getString('notes')),
            'contacts' => trim($request->request->getString('contacts')),
            'links' => trim($request->request->getString('links')),
            'reset' => [],
        ];
    }

    /**
     * @param array{key: string, name: string, owner: string, notes: string, contacts: string, links: string, reset: list<string>} $values
     */
    private static function stored(string $field, array $values): mixed
    {
        $lines = static fn (string $text): array => array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), static fn (string $line): bool => '' !== $line));

        return match ($field) {
            'contacts' => [] === ($contacts = PartnerStore::contacts(array_map(static function (string $line): array {
                $parts = array_map('trim', explode('|', $line));

                return ['name' => $parts[0], 'email' => $parts[1] ?? '', 'phone' => $parts[2] ?? '', 'role' => $parts[3] ?? ''];
            }, $lines($values['contacts'])))) ? null : $contacts,
            'links' => [] === ($links = PartnerStore::links(array_reduce($lines($values['links']), static function (array $links, string $line): array {
                [$label, $url] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
                if ('' === $url) {
                    [$label, $url] = [parse_url($label, \PHP_URL_HOST) ?: $label, $label];
                }
                $links[$label] = $url;

                return $links;
            }, []))) ? null : $links,
            default => '' === $values[$field] ? null : $values[$field],
        };
    }

    private static function rank(string $tone): int
    {
        return ['critical' => 3, 'warning' => 2, 'ok' => 1][$tone] ?? 0;
    }
}
