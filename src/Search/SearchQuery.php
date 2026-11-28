<?php

declare(strict_types=1);

namespace Switchyard\Kit\Search;

/**
 * What the user typed in the suite search, with the provider's limit and time budget.
 */
final readonly class SearchQuery
{
    /**
     * @param float $deadline when the provider's budget runs out, in seconds on the hrtime clock
     *
     * @internal the kit builds the query; a provider reads text and limit, and calls expired() and within()
     */
    public function __construct(
        public string $text,
        public int $limit,
        public float $deadline,
    ) {
    }

    public static function within(string $text, int $limit, int $budgetMs): self
    {
        return new self($text, $limit, self::now() + $budgetMs / 1000);
    }

    /**
     * Whether the budget is spent. Check it between queries, and stop when it is.
     */
    public function expired(): bool
    {
        return self::now() >= $this->deadline;
    }

    public static function now(): float
    {
        return hrtime(true) / 1e9;
    }
}
