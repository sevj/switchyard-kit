<?php

declare(strict_types=1);

namespace Switchyard\Kit\Suite;

use Psr\Log\LoggerInterface;
use Switchyard\Kit\Activity\ActivityEntry;
use Switchyard\Kit\Activity\ActivityProviderInterface;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Summary\ProductSummary;
use Switchyard\Kit\Summary\ProductSummaryProviderInterface;

/**
 * The suite's home page (suite.md 2.8): one card per product the user can open, and the products'
 * activity merged by date. "Needs attention" comes from the health report.
 *
 * @internal
 */
final readonly class Overview
{
    public const int MAX_FIGURES = 3;
    public const int MAX_LINES = 3;
    public const int ACTIVITY_PER_PRODUCT = 10;
    public const int ACTIVITY = 15;

    /**
     * @param iterable<ProductSummaryProviderInterface> $summaries
     * @param iterable<ActivityProviderInterface>       $activities
     */
    public function __construct(
        private SuiteProducts $products,
        private HealthReport $health,
        private iterable $summaries,
        private iterable $activities,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return list<ProductCard>
     */
    public function cards(): array
    {
        $summaries = [];

        foreach ($this->summaries as $provider) {
            $summaries[$provider->product()] ??= $provider;
        }

        $cards = [];

        foreach ($this->products->openable() as $id => $product) {
            $summary = null;
            $failed = false;

            if (isset($summaries[$id])) {
                try {
                    $summary = $summaries[$id]->summary();
                    $summary = new ProductSummary(\array_slice($summary->figures, 0, self::MAX_FIGURES), \array_slice($summary->lines, 0, self::MAX_LINES));
                } catch (\Throwable $exception) {
                    $failed = true;
                    $this->logger?->error('The summary provider of {product} failed: {message}', ['product' => $id, 'message' => $exception->getMessage(), 'exception' => $exception]);
                }
            }

            $checks = $this->health->byProduct()[$id] ?? null;
            $cards[] = new ProductCard($product, $this->products->home($product), null === $checks ? null : $this->health->status($id), $summary, $failed, \count(array_filter($checks ?? [], static fn ($check): bool => $check->status->severity() >= HealthStatus::Warning->severity())));
        }

        return $cards;
    }

    /**
     * @return list<array{product: string, entry: ActivityEntry}> newest first
     */
    public function activity(int $limit = self::ACTIVITY): array
    {
        $entries = [];

        foreach ($this->activities as $provider) {
            $product = $provider->product();

            if (!$this->products->canOpen($product)) {
                continue;
            }

            try {
                $count = 0;

                foreach ($provider->recent(self::ACTIVITY_PER_PRODUCT) as $entry) {
                    $entries[] = ['product' => $product, 'entry' => $entry];

                    if (++$count >= self::ACTIVITY_PER_PRODUCT) {
                        break;
                    }
                }
            } catch (\Throwable $exception) {
                $this->logger?->error('The activity provider of {product} failed: {message}', ['product' => $product, 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        usort($entries, static fn (array $a, array $b): int => $b['entry']->at <=> $a['entry']->at);

        return \array_slice($entries, 0, $limit);
    }
}
