<?php

declare(strict_types=1);

namespace Switchyard\Kit\Activity;

/**
 * An activity provider whose older entries can be read, page by page, on the suite's activity page. A provider
 * that only implements recent() shows on the first page only.
 */
interface PagedActivityProviderInterface extends ActivityProviderInterface
{
    /**
     * @return iterable<ActivityEntry> newest first, strictly before $before when given, at most $limit
     */
    public function page(?\DateTimeImmutable $before, int $limit): iterable;
}
