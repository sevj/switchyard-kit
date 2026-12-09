<?php

declare(strict_types=1);

namespace Switchyard\Kit\Twig;

use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\AlertRuleLinkInterface;
use Switchyard\Kit\Correlation\ObjectLinks;
use Switchyard\Kit\Shell\MarkRenderer;
use Switchyard\Kit\Shell\Shell;
use Switchyard\Kit\Shell\ShellAddonInterface;
use Switchyard\Kit\Shell\ShellBuilder;
use Switchyard\Kit\Suite\OrderedProviders;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * `sy_shell(product = null)` gives the shell template its current product, menu and products.
 * `sy_product(id, size = 16)` shows a product's mark before its name, wherever a page names it.
 * `sy_object(reference)` shows another product's object with its product's mark, its link and its state.
 * `sy_objects_preload(references)` prints nothing: called before a list that shows many objects with sy_object(), it lets
 * each product read its own at once instead of one query per object.
 * `sy_shell_addons()` prints the markup the products add to every page (ShellAddonInterface).
 * `text|sy_products` puts its mark before each product a sentence names: "the caller or Fluxx decides".
 *
 * @internal
 */
final class ShellExtension extends AbstractExtension
{
    public function __construct(
        private readonly ShellBuilder $builder,
        private readonly ?AlertRuleLinkInterface $alertRules = null,
        private readonly ?ObjectLinks $objects = null,
        /** @var iterable<ShellAddonInterface> */
        private readonly iterable $addons = [],
    ) {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('sy_products', $this->products(...), ['needs_environment' => true, 'pre_escape' => 'html', 'is_safe' => ['html']])];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('sy_shell', $this->shell(...)),
            new TwigFunction('sy_product', $this->product(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('sy_mark', $this->mark(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('sy_object', $this->object(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('sy_objects_preload', $this->preload(...)),
            new TwigFunction('sy_alert_rule_url', $this->alertRuleUrl(...)),
            new TwigFunction('sy_shell_addons', $this->addons(...), ['is_safe' => ['html']]),
        ];
    }

    public function addons(): string
    {
        $markup = '';
        foreach ($this->addons as $addon) {
            $markup .= $addon->render();
        }

        return $markup;
    }

    /**
     * @param iterable<ObjectReference|string|null> $references
     */
    public function preload(iterable $references): string
    {
        $this->objects?->preload($references);

        return '';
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

    /**
     * Another product's object, as "started by" or "caused by" show it: its product's mark, its label linked
     * to its page, and its state when its product gives one. The reference itself when no product resolves it.
     */
    public function object(Environment $twig, mixed $reference, bool $link = true): string
    {
        $object = $this->objects?->resolve(\is_string($reference) || $reference instanceof \Stringable ? (string) $reference : null);
        if (null === $object) {
            return \is_scalar($reference) ? htmlspecialchars((string) $reference, \ENT_QUOTES | \ENT_HTML5) : '';
        }

        $label = htmlspecialchars($object['label'], \ENT_QUOTES | \ENT_HTML5);
        $label = $link && null !== $object['url'] ? \sprintf('<a href="%s">%s</a>', htmlspecialchars($object['url'], \ENT_QUOTES | \ENT_HTML5), $label) : \sprintf('<span>%s</span>', $label);
        $state = null !== $object['state'] ? \sprintf(' <span class="sy-badge %s">%s</span>', preg_match('/^[a-z]+$/', $object['state']['tone']) ? $object['state']['tone'] : 'neutral', htmlspecialchars($object['state']['label'], \ENT_QUOTES | \ENT_HTML5)) : '';
        $markup = '' !== $object['product'] ? (new MarkRenderer($this->builder, $twig))->render($object['product']) : null;
        if (null === $markup) {
            return $label.$state;
        }

        return \sprintf('<span class="sy-product"><span class="sy-product-mark" aria-hidden="true">%s</span>%s</span>%s', $markup, $label, $state);
    }

    /**
     * A sentence (a translated message, a health check's detail, an alert's message) with the mark of each
     * product it names: "the caller or Fluxx decides". Only the names as written in prose are marked, capitalized
     * and whole ("Fluxx", never "fluxx:run:12"); a product this application does not install keeps its name alone.
     * The sentence arrives escaped.
     */
    public function products(Environment $twig, string $text): string
    {
        $names = implode('|', array_map(static fn (string $id): string => ucfirst($id), [...OrderedProviders::DEFAULT_ORDER, ShellBuilder::KIT]));

        return preg_replace_callback('/(?<![\w:\/.-])('.$names.')(?![\w:\/-])/u', function (array $match) use ($twig): string {
            $id = strtolower($match[1]);

            return null === (new MarkRenderer($this->builder, $twig))->render($id) ? $match[1] : $this->product($twig, $id, 16, true);
        }, $text) ?? $text;
    }
}
