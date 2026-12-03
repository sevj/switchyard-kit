<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

/**
 * @internal
 */
final readonly class ShellProduct
{
    public function __construct(
        public string $id,
        public string $name,
        public string $version,
        public string $mark,
        public ?string $tagline,
        public string $href,
        public bool $current,
        public bool $development = false,
    ) {
    }

    public function markIsMarkup(): bool
    {
        return str_starts_with(ltrim($this->mark), '<');
    }
}
