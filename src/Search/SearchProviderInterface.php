<?php

declare(strict_types=1);

namespace Switchyard\Kit\Search;

/**
 * A product's results in the suite search (Ctrl K, suite.md 3.3). Services implementing it are
 * tagged `switchyard.search` automatically.
 *
 * The provider returns only what the current user may open. The kit reads the results lazily and
 * stops once the query's deadline has passed: a provider still busy by then is left out and named as
 * too slow. Run one bounded query per type, and check $query->expired() between them.
 */
interface SearchProviderInterface
{
    public function product(): string;

    /**
     * @return iterable<SearchResult> at most $query->limit
     */
    public function search(SearchQuery $query): iterable;
}
