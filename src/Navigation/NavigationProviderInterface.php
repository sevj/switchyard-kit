<?php

declare(strict_types=1);

namespace Switchyard\Kit\Navigation;

/**
 * The side menu of a product. Services implementing it are tagged `switchyard.navigation`
 * automatically; several providers for the same product are listed in the order of their priority.
 */
interface NavigationProviderInterface
{
    /**
     * The id of the product this menu belongs to.
     */
    public function product(): string;

    /**
     * @return list<NavSection>
     */
    public function sections(): array;
}
