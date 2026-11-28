<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

/**
 * What the shell template renders: the current product, its menu and the installed products.
 *
 * @internal
 */
final readonly class Shell
{
    /**
     * @param list<ShellProduct> $products
     * @param list<ShellSection> $sections
     */
    public function __construct(
        public ShellProduct $product,
        public array $products,
        public array $sections,
        public string $environment,
        public string $symfonyVersion,
        public ?string $user = null,
    ) {
    }

    /**
     * The suite bar and the product launcher appear from two installed products.
     */
    public function suite(): bool
    {
        return \count($this->products) > 1;
    }
}
