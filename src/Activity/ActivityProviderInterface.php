<?php

declare(strict_types=1);

namespace Switchyard\Kit\Activity;

/**
 * A product's recent activity, merged by date into the feed of the suite's home page (suite.md 2.8).
 * Services implementing it are tagged `switchyard.activity` automatically. The provider leaves out
 * what the current user may not see in its product.
 */
interface ActivityProviderInterface
{
    public function product(): string;

    /**
     * @return iterable<ActivityEntry> newest first, at most $limit
     */
    public function recent(int $limit): iterable;
}
