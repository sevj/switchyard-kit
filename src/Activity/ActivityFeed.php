<?php

declare(strict_types=1);

namespace Switchyard\Kit\Activity;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Correlation\CausedFactsProviderInterface;
use Switchyard\Kit\Navigation\Tone;
use Switchyard\Kit\Suite\SuiteProducts;

/**
 * The suite's activity page: every product's entries merged by date, a unit of work as one line with what the
 * other products know it caused, and the entries that belong to a line shown of the page folded into it.
 *
 * @internal
 */
final readonly class ActivityFeed
{
    public const int PAGE = 30;

    /**
     * @param iterable<ActivityProviderInterface> $providers
     * @param iterable<object>                    $facts     services tagged switchyard.caused_facts_provider
     * @param int                                 $budgetMs  the time a product may take for the facts of a page
     */
    public function __construct(
        private SuiteProducts $products,
        private iterable $providers,
        private iterable $facts = [],
        private int $budgetMs = 300,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return array{rows: list<ActivityRow>, next: ?\DateTimeImmutable, products: list<string>}
     */
    public function page(?\DateTimeImmutable $before = null, ?string $product = null, bool $attention = false, int $limit = self::PAGE): array
    {
        $entries = [];
        $products = [];
        foreach ($this->providers as $provider) {
            $id = $provider->product();
            if (!$this->products->canOpen($id)) {
                continue;
            }
            $products[] = $id;
            if (null !== $product && $product !== $id) {
                continue;
            }
            try {
                $read = $provider instanceof PagedActivityProviderInterface ? $provider->page($before, $limit + 1) : (null === $before ? $provider->recent($limit + 1) : []);
                foreach ($read as $entry) {
                    if (null !== $before && $entry->at >= $before) {
                        continue;
                    }
                    if ($attention && !\in_array($entry->tone, [Tone::Warning, Tone::Bad], true)) {
                        continue;
                    }
                    $entries[] = new ActivityRow($id, $entry);
                }
            } catch (\Throwable $exception) {
                $this->logger?->error('The activity provider of {product} failed: {message}', ['product' => $id, 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        usort($entries, static fn (ActivityRow $a, ActivityRow $b): int => $b->entry->at <=> $a->entry->at);
        $next = \count($entries) > $limit ? $entries[$limit - 1]->entry->at : null;
        $page = \array_slice($entries, 0, $limit);

        $bySubject = [];
        foreach ($page as $row) {
            if (null !== $row->entry->subject) {
                $bySubject[(string) $row->entry->subject] ??= $row;
            }
        }
        $rows = [];
        foreach ($page as $row) {
            $owner = null !== $row->entry->causedBy ? ($bySubject[(string) $row->entry->causedBy] ?? null) : null;
            if (null !== $owner && $owner !== $row) {
                $owner->fold($row->product, $row->entry);
            } else {
                $rows[] = $row;
            }
        }

        $this->addFacts($rows);

        return ['rows' => $rows, 'next' => $next, 'products' => array_values(array_unique($products))];
    }

    /**
     * @param list<ActivityRow> $rows
     */
    private function addFacts(array $rows): void
    {
        if (!interface_exists(CausedFactsProviderInterface::class)) {
            return;
        }
        foreach ($this->facts as $provider) {
            if (!$provider instanceof CausedFactsProviderInterface || !$this->products->canOpen($provider->product())) {
                continue;
            }
            $spent = 0.0;
            foreach ($rows as $row) {
                // A product past its budget is left out of the rest of the page rather than slowing it down.
                if (null === $row->entry->subject || $spent > $this->budgetMs) {
                    continue;
                }
                $start = hrtime(true);
                try {
                    foreach (\array_slice($provider->factsFor($row->entry->subject), 0, 4) as $fact) {
                        $row->facts[] = ['product' => $provider->product(), 'text' => $fact->text, 'tone' => $fact->tone->value, 'url' => $fact->url];
                    }
                } catch (\Throwable $exception) {
                    $this->logger?->error('The caused facts of {product} failed: {message}', ['product' => $provider->product(), 'message' => $exception->getMessage(), 'exception' => $exception]);
                }
                $spent += (hrtime(true) - $start) / 1e6;
            }
        }
    }
}
