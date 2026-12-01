<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkActivity;
use Switchyard\Contracts\Link\LinkActivityProviderInterface;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkKind;

/**
 * Beta watches the same orders that alpha's source starts it with (as Fluxx sees the runs Tollbooth started), in
 * two entries that add up to five.
 */
final class BetaWatchesOrders implements LinkActivityProviderInterface
{
    public function activity(\DateTimeImmutable $since): iterable
    {
        $link = new Link(LinkEnd::fromString('alpha:source:orders'), LinkEnd::fromString('beta:job:import'), LinkKind::Starts, 'beta');
        yield new LinkActivity($link, 3, 0, new \DateTimeImmutable('-3 minutes'));
        yield new LinkActivity($link, 2, 1, new \DateTimeImmutable('-30 seconds'), new \DateTimeImmutable('-40 seconds'));
    }
}
