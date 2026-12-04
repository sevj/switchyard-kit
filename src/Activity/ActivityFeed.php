<?php

declare(strict_types=1);

namespace Switchyard\Kit\Activity;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Correlation\CausedFact;
use Switchyard\Contracts\Correlation\CausedFactsProviderInterface;
use Switchyard\Kit\Correlation\CausedFactsBatchInterface;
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

    /** The entries read at most for a second that fills a page on its own. */
    private const int SECOND = 500;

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
        [$entries, $products] = $this->collect($before, $product, $attention, $limit + 1);
        $page = $entries;
        $next = null;
        if (\count($entries) > $limit) {
            // The cursor is a second, as the products store their times: the entries of the second the page would
            // cut through all go to the next page, which asks for what happened up to the end of that second.
            $boundary = $entries[$limit - 1]->entry->at->getTimestamp();
            $page = array_values(array_filter(\array_slice($entries, 0, $limit), static fn (ActivityRow $row): bool => $row->entry->at->getTimestamp() > $boundary));
            $next = new \DateTimeImmutable('@'.($boundary + 1));
            if ([] === $page) {
                // A whole page within one second: that second alone, all of it, then what happened before it.
                [$second] = $this->collect(new \DateTimeImmutable('@'.($boundary + 1)), $product, $attention, self::SECOND);
                $page = array_values(array_filter($second, static fn (ActivityRow $row): bool => $row->entry->at->getTimestamp() === $boundary));
                $next = new \DateTimeImmutable('@'.$boundary);
            }
        }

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

        return ['rows' => $rows, 'next' => $next, 'products' => $products];
    }

    /**
     * @return array{0: list<ActivityRow>, 1: list<string>} the entries, newest first, and the products the user can open
     */
    private function collect(?\DateTimeImmutable $before, ?string $product, bool $attention, int $limit): array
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
                $read = $provider instanceof PagedActivityProviderInterface ? $provider->page($before, $limit, $attention) : (null === $before ? $provider->recent($limit) : []);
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

        return [$entries, array_values(array_unique($products))];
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
            if ($provider instanceof CausedFactsBatchInterface) {
                $this->addFactsAtOnce($provider, $provider->product(), $rows);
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
                    self::addTo($row, $provider->product(), $provider->factsFor($row->entry->subject));
                } catch (\Throwable $exception) {
                    $this->logger?->error('The caused facts of {product} failed: {message}', ['product' => $provider->product(), 'message' => $exception->getMessage(), 'exception' => $exception]);
                }
                $spent += (hrtime(true) - $start) / 1e6;
            }
        }
    }

    /**
     * @param list<ActivityRow> $rows
     */
    private function addFactsAtOnce(CausedFactsBatchInterface $provider, string $product, array $rows): void
    {
        $works = [];
        foreach ($rows as $row) {
            if (null !== $row->entry->subject) {
                $works[(string) $row->entry->subject] = $row->entry->subject;
            }
        }
        if ([] === $works) {
            return;
        }

        try {
            $facts = $provider->factsForEach(array_values($works));
        } catch (\Throwable $exception) {
            $this->logger?->error('The caused facts of {product} failed: {message}', ['product' => $product, 'message' => $exception->getMessage(), 'exception' => $exception]);

            return;
        }
        foreach ($rows as $row) {
            if (null !== $row->entry->subject) {
                self::addTo($row, $product, $facts[(string) $row->entry->subject] ?? []);
            }
        }
    }

    /**
     * @param list<CausedFact> $facts
     */
    private static function addTo(ActivityRow $row, string $product, array $facts): void
    {
        foreach (\array_slice($facts, 0, 4) as $fact) {
            $row->facts[] = ['product' => $product, 'text' => $fact->text, 'tone' => $fact->tone->value, 'url' => $fact->url];
        }
    }
}
