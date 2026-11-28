<?php

declare(strict_types=1);

namespace Switchyard\Kit\Twig;

use Switchyard\Kit\Shell\Shell;
use Switchyard\Kit\Shell\ShellBuilder;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `sy_shell(product = null)` gives the shell template its current product, menu and products.
 *
 * @internal
 */
final class ShellExtension extends AbstractExtension
{
    public function __construct(private readonly ShellBuilder $builder)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('sy_shell', $this->shell(...)),
        ];
    }

    public function shell(?string $product = null): Shell
    {
        return $this->builder->build($product);
    }
}
