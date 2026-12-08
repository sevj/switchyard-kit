<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

/**
 * @internal
 */
final readonly class ShellSection
{
    /**
     * @param list<ShellItem>    $items
     * @param list<ShellSection> $sections    the sections within this one, which fold
     * @param bool               $collapsible whether it folds under its label
     * @param bool               $current     whether it holds the current page, at any depth
     * @param ?string            $key         names it in the browser's memory of what was left open
     */
    public function __construct(
        public ?string $label,
        public ?string $domain,
        public array $items,
        public array $sections = [],
        public bool $collapsible = false,
        public bool $current = false,
        public ?string $key = null,
    ) {
    }

    /**
     * The entries of this section and of every section within it.
     */
    public function count(): int
    {
        return \count($this->items) + array_sum(array_map(static fn (self $section): int => $section->count(), $this->sections));
    }
}
