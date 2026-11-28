<?php

declare(strict_types=1);

namespace Switchyard\Kit\Summary;

/**
 * The figures and lines of a product's card on the suite's home page: each product chooses them
 * (suite.md 2.8). Services implementing it are tagged `switchyard.summary` automatically.
 *
 * The card's colour comes from the product's health, not from here. A product without a provider
 * gets a card with its name and launcher summary.
 */
interface ProductSummaryProviderInterface
{
    public function product(): string;

    public function summary(): ProductSummary;
}
