<?php

declare(strict_types=1);

namespace Switchyard\Kit\Twig;

use Switchyard\Kit\Shell\MarkRenderer;
use Switchyard\Kit\Shell\Shell;
use Switchyard\Kit\Shell\ShellBuilder;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `sy_shell(product = null)` gives the shell template its current product, menu and products.
 * `sy_product(id, size = 16)` shows a product's mark before its name, wherever a page names it.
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
            new TwigFunction('sy_product', $this->product(...), ['needs_environment' => true, 'is_safe' => ['html']]),
        ];
    }

    public function shell(?string $product = null): Shell
    {
        return $this->builder->build($product);
    }

    /**
     * The product's mark and id (or, `named`, its display name), kept together on one line. An unknown
     * id shows the id alone.
     */
    public function product(Environment $twig, string $id, int $size = 16, bool $named = false): string
    {
        $markup = (new MarkRenderer($this->builder, $twig))->render($id);
        $name = htmlspecialchars(($named ? $this->builder->productName($id) : null) ?? $id, \ENT_QUOTES | \ENT_HTML5);

        if (null === $markup) {
            return $name;
        }

        $box = \sprintf('<span class="sy-product-mark" aria-hidden="true" style="display: inline-flex; flex: none; width: %1$dpx; height: %1$dpx; overflow: hidden; vertical-align: -3px">%2$s</span>', $size, $markup);

        return \sprintf('<span class="sy-product" style="display: inline-flex; align-items: center; gap: 6px; white-space: nowrap">%s%s</span>', $box, $name);
    }
}
