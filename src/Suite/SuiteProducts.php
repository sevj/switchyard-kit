<?php

declare(strict_types=1);

namespace Switchyard\Kit\Suite;

use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\Shell\ProductAccess;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The installed products, and those the current user can open: the suite pages only ask the latter's
 * providers.
 *
 * @internal
 */
final class SuiteProducts
{
    /**
     * The id under which the kit's own pages and results (users) appear.
     */
    public const string KIT = 'switchyard';

    /** @var array<string, ProductInterface>|null */
    private ?array $all = null;

    /**
     * @param iterable<ProductInterface> $products
     */
    public function __construct(
        private readonly iterable $products,
        private readonly UrlGeneratorInterface $urls,
        private readonly ?ProductAccess $access = null,
    ) {
    }

    /**
     * @return array<string, ProductInterface> by id, in registration order
     */
    public function all(): array
    {
        if (null === $this->all) {
            $this->all = [];

            foreach ($this->products as $product) {
                $this->all[$product->id()] ??= $product;
            }
        }

        return $this->all;
    }

    /**
     * @return array<string, ProductInterface> the products whose home the current user can open
     */
    public function openable(): array
    {
        return array_filter($this->all(), fn (ProductInterface $product): bool => $this->canOpen($product->id()));
    }

    public function canOpen(string $id): bool
    {
        $product = $this->all()[$id] ?? null;

        return null !== $product && (null === $this->access || $this->access->canOpen($this->home($product)));
    }

    public function home(ProductInterface $product): string
    {
        return $this->urls->generate($product->homeRoute());
    }
}
