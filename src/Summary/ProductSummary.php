<?php

declare(strict_types=1);

namespace Switchyard\Kit\Summary;

/**
 * What a product's card on the suite's home page shows beside its name and health (suite.md 2.8).
 * The kit keeps the first three figures and the first three lines.
 */
final readonly class ProductSummary
{
    /**
     * @param list<SummaryFigure> $figures
     * @param list<SummaryLine>   $lines
     */
    public function __construct(
        public array $figures = [],
        public array $lines = [],
    ) {
    }
}
