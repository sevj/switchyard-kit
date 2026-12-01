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
     * @param \DateTimeImmutable|null $before    the page's cursor, to the second: entries strictly before it
     * @param bool                    $attention only the entries that need attention (the warning and bad tones), so
     *                                           a page of them is full even after many entries that went well
     *
     * @return iterable<ActivityEntry> newest first, at most $limit
     */
    public function page(?\DateTimeImmutable $before, int $limit, bool $attention = false): iterable;
}
