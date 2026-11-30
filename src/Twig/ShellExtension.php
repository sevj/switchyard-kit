<?php

declare(strict_types=1);

namespace Switchyard\Kit\Twig;

use Switchyard\Contracts\Signal\AlertRuleLinkInterface;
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
    public function __construct(
        private readonly ShellBuilder $builder,
        private readonly ?AlertRuleLinkInterface $alertRules = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('sy_shell', $this->shell(...)),
            new TwigFunction('sy_product', $this->product(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('sy_mark', $this->mark(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('sy_alert_rule_url', $this->alertRuleUrl(...)),
        ];
    }

    public function shell(?string $product = null): Shell
    {
        return $this->builder->build($product);
    }

    /**
     * Where to create an alert rule on $alertType, pre-filled with $attributes, for a "Create an alert" link:
     * null without an alerting product (Flagman), for an unknown type or a user who may not create rules.
     *
     * @param array<string, string|int|bool> $attributes
     */
    public function alertRuleUrl(string $alertType, array $attributes = []): ?string
    {
        return $this->alertRules?->newRuleUrl($alertType, array_map(static fn (string|int|bool $value): string => \is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, $attributes));
    }

    /**
     * The product's mark alone, at any size: the one of the menu and the launcher, drawn with the theme's
     * colors (a favicon file keeps fixed ones). Nothing for an unknown id.
     */
    public function mark(Environment $twig, string $id, int $size = 16): string
    {
        $markup = (new MarkRenderer($this->builder, $twig))->render($id);
        if (null === $markup) {
            return '';
        }

        return \sprintf('<span class="sy-product-mark" aria-hidden="true"%s>%s</span>', 16 === $size ? '' : \sprintf(' style="--mark: %dpx"', $size), $markup);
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

        // switchyard-ui styles .sy-product and .sy-product-mark; only a size other than 16 px is set here.
        $box = \sprintf('<span class="sy-product-mark" aria-hidden="true"%s>%s</span>', 16 === $size ? '' : \sprintf(' style="--mark: %dpx"', $size), $markup);

        return \sprintf('<span class="sy-product">%s%s</span>', $box, $name);
    }
}
