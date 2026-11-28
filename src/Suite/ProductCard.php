<?php

declare(strict_types=1);

namespace Switchyard\Kit\Suite;

use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\Summary\ProductSummary;

/**
 * One product's card on the suite's home page.
 *
 * @internal
 */
final readonly class ProductCard
{
    /**
     * @param ?HealthStatus $status   null when the product has no health provider
     * @param bool          $failed   whether its summary provider threw
     * @param int           $problems its warning and critical checks
     */
    public function __construct(
        public ProductInterface $product,
        public string $href,
        public ?HealthStatus $status,
        public ?ProductSummary $summary,
        public bool $failed,
        public int $problems,
    ) {
    }

    public function markIsMarkup(): bool
    {
        return str_starts_with(ltrim($this->product->mark()), '<');
    }
}
