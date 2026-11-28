<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

/**
 * @internal
 */
final readonly class ShellSection
{
    /**
     * @param list<ShellItem> $items
     */
    public function __construct(
        public ?string $label,
        public ?string $domain,
        public array $items,
    ) {
    }
}
