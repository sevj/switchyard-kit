<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

/**
 * @internal
 */
final readonly class ShellItem
{
    public function __construct(
        public string $label,
        public ?string $domain,
        public string $href,
        public ?string $icon,
        public bool $active,
        public ?int $counter,
        public ?string $counterTone,
    ) {
    }

    public function iconIsMarkup(): bool
    {
        return null !== $this->icon && str_starts_with(ltrim($this->icon), '<');
    }
}
