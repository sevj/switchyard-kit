<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Kit\Navigation\NavigationProviderInterface;
use Switchyard\Kit\Navigation\NavItem;
use Switchyard\Kit\Navigation\NavSection;
use Switchyard\Kit\Navigation\Tone;

final class AlphaNavigation implements NavigationProviderInterface
{
    public function product(): string
    {
        return 'alpha';
    }

    public function sections(): array
    {
        return [
            new NavSection([
                new NavItem('nav.home', 'alpha_home', icon: 'map', domain: 'fixtures'),
                new NavItem(
                    'Items',
                    'alpha_items',
                    icon: 'list',
                    active: static fn (string $route): bool => \in_array($route, ['alpha_items', 'alpha_item'], true),
                    counter: 3,
                    counterTone: Tone::Running,
                ),
                new NavItem('Hidden', 'alpha_home', visible: false),
            ]),
            new NavSection([
                new NavItem('Settings', 'alpha_item', ['id' => 'settings'], icon: '<svg class="inline-icon" aria-hidden="true"></svg>', active: false, counter: 0),
            ], label: 'Admin'),
            new NavSection([], 'Library', sections: [
                new NavSection([
                    new NavItem('Books', 'alpha_item', ['id' => 'books'], active: static fn (string $route, array $parameters): bool => 'books' === ($parameters['id'] ?? null)),
                ], 'Books', sections: [
                    new NavSection([new NavItem('Poems', 'alpha_item', ['id' => 'poems'], active: false)], 'Poems'),
                ]),
                new NavSection([new NavItem('Gone', 'alpha_home', visible: false)], 'Empty'),
            ], collapsible: true),
        ];
    }
}
