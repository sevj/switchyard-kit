<?php

declare(strict_types=1);

namespace Switchyard\Kit\Navigation;

/**
 * A group of entries in a product's side menu. Sections are separated by a line; a section with a
 * label shows it above its entries.
 *
 * A section can hold sections of its own, as deep as needed: they come after its entries and always fold,
 * under their label. A top-level section folds too when `$collapsible` is set. A folded section opens when it
 * holds the current page; otherwise the browser remembers whether the user left it open.
 */
final readonly class NavSection
{
    /**
     * @param list<NavItem>    $items
     * @param ?string          $label       a translation key in `$domain`, or the text itself when `$domain` is null;
     *                                      a section that folds needs one
     * @param list<NavSection> $sections    the sections within this one
     * @param bool             $collapsible whether this section folds under its label (sections within another always do)
     */
    public function __construct(
        public array $items,
        public ?string $label = null,
        public ?string $domain = null,
        public array $sections = [],
        public bool $collapsible = false,
    ) {
    }
}
