<?php

declare(strict_types=1);

namespace Switchyard\Kit\Suite;

/**
 * The products, or one kind of their providers, in the suite's order (`switchyard.products_order`): the way the
 * work flows, from what comes in to what warns. A product the order does not name comes after, in the order the
 * application registers it. Every list of the suite (launcher, menu, overview, health, search, partners) reads
 * its products through one of these, so the order is the same everywhere and does not hang on the bundles'.
 *
 * @internal
 *
 * @template T of object
 *
 * @implements \IteratorAggregate<int, T>
 */
final class OrderedProviders implements \IteratorAggregate
{
    /** The order of the suite's own products, from what comes in to what warns. */
    public const array DEFAULT_ORDER = ['tollbooth', 'fluxx', 'signalbox', 'headway', 'flagman'];

    /** @var list<T>|null */
    private ?array $sorted = null;

    /**
     * @param iterable<T>  $items
     * @param list<string> $order  product ids, first first
     * @param string       $method the method that gives an item's product id: `id` for a product, `product` for
     *                             a provider
     */
    public function __construct(
        private readonly iterable $items,
        private readonly array $order = self::DEFAULT_ORDER,
        private readonly string $method = 'product',
    ) {
    }

    /**
     * @return \ArrayIterator<int, T>
     */
    public function getIterator(): \ArrayIterator
    {
        if (null === $this->sorted) {
            $rank = array_flip($this->order);
            $ranked = [];
            foreach ($this->items as $item) {
                $product = $item->{$this->method}();
                $ranked[] = [$rank[\is_string($product) ? $product : ''] ?? \count($rank), \count($ranked), $item];
            }
            // Ties (several providers of one product, or products the order does not name) keep their
            // registration order.
            usort($ranked, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $this->sorted = array_column($ranked, 2);
        }

        return new \ArrayIterator($this->sorted);
    }
}
