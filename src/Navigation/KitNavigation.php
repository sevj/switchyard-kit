<?php

declare(strict_types=1);

namespace Switchyard\Kit\Navigation;

use Switchyard\Kit\Shell\ShellBuilder;
use Switchyard\Kit\User\User;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The menu of the kit's own pages (the suite's app, suite.md 2.2): the overview and the suite's
 * health, then the users and My account when the suite manages its users.
 *
 * @internal
 */
final readonly class KitNavigation implements NavigationProviderInterface
{
    public function __construct(
        private bool $users = false,
        private ?AuthorizationCheckerInterface $authorization = null,
    ) {
    }

    public function product(): string
    {
        return ShellBuilder::KIT;
    }

    public function sections(): array
    {
        $sections = [
            new NavSection([
                new NavItem('shell.nav.overview', 'switchyard_home', icon: 'grid', domain: 'switchyard'),
                new NavItem('shell.nav.yard', 'switchyard_yard', icon: 'map', domain: 'switchyard'),
                new NavItem('shell.nav.activity', 'switchyard_activity', icon: 'pulse', domain: 'switchyard'),
                new NavItem('shell.nav.partners', 'switchyard_partners', icon: 'swap', domain: 'switchyard', active: static fn (string $route): bool => str_starts_with($route, 'switchyard_partner')),
            ]),
        ];

        if ($this->users) {
            $sections[] = new NavSection([
                new NavItem('shell.nav.users', 'switchyard_users', icon: 'users', domain: 'switchyard', active: static fn (string $route): bool => str_starts_with($route, 'switchyard_user'), visible: true === $this->authorization?->isGranted(User::SUITE_ADMIN)),
                new NavItem('shell.nav.account', 'switchyard_account', icon: 'key', domain: 'switchyard'),
            ]);
        }

        return $sections;
    }
}
