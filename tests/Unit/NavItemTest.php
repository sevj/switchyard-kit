<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Navigation\NavItem;

final class NavItemTest extends TestCase
{
    public function testAnItemIsActiveOnItsOwnRouteByDefault(): void
    {
        $item = new NavItem('Runs', 'fluxx_run_index');

        self::assertTrue($item->isActive('fluxx_run_index', []));
        self::assertFalse($item->isActive('fluxx_run_active', []));
        self::assertFalse($item->isActive(null, []));
    }

    public function testAClosureDecidesFromTheRouteAndItsParameters(): void
    {
        $item = new NavItem('Endpoints', 'tollbooth_endpoints', active: static fn (string $route, array $parameters): bool => str_starts_with($route, 'tollbooth_endpoint') && 'shop' === ($parameters['group'] ?? null));

        self::assertTrue($item->isActive('tollbooth_endpoint', ['group' => 'shop']));
        self::assertFalse($item->isActive('tollbooth_endpoint', ['group' => 'partner']));
    }

    public function testABooleanWins(): void
    {
        self::assertTrue((new NavItem('Map', 'tollbooth_map', active: true))->isActive(null, []));
        self::assertFalse((new NavItem('Map', 'tollbooth_map', active: false))->isActive('tollbooth_map', []));
    }
}
