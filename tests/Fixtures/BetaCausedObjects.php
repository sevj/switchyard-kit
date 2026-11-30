<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Contracts\Correlation\CausedObjectsProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;

/**
 * Beta's calls started by alpha's run 42 and its step "push"; registered without a tag, so autoconfiguration
 * has to find it.
 */
final class BetaCausedObjects implements CausedObjectsProviderInterface
{
    public function causedBy(ObjectReference $cause, int $limit = 20): array
    {
        return match ((string) $cause) {
            'alpha:run:42' => [new ObjectReference('beta', 'call', 'c2'), new ObjectReference('beta', 'call', 'c1')],
            'alpha:step:42/push' => [new ObjectReference('beta', 'call', 'c2'), new ObjectReference('beta', 'call', 'missing')],
            'alpha:run:boom' => throw new \RuntimeException('Beta is down.'),
            default => [],
        };
    }
}
