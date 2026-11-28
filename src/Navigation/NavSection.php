<?php

declare(strict_types=1);

namespace Switchyard\Kit\Navigation;

/**
 * A group of entries in a product's side menu. Sections are separated by a line; a section with a
 * label shows it above its entries.
 */
final readonly class NavSection
{
    /**
     * @param list<NavItem> $items
     * @param ?string       $label a translation key in `$domain`, or the text itself when `$domain` is null
     */
    public function __construct(
        public array $items,
        public ?string $label = null,
        public ?string $domain = null,
    ) {
    }
}
