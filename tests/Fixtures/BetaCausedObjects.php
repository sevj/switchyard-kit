<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Contracts\Correlation\CausedObjectsProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Kit\Correlation\CausedListProviderInterface;

/**
 * Beta's calls started by alpha's run 42, its step "push", and its step "sync", which called the same endpoint
 * 60 times; registered without a tag, so autoconfiguration has to find it.
 */
final class BetaCausedObjects implements CausedObjectsProviderInterface, CausedListProviderInterface
{
    public function causedBy(ObjectReference $cause, int $limit = 20): array
    {
        return match ((string) $cause) {
            'alpha:run:42' => [new ObjectReference('beta', 'call', 'c2'), new ObjectReference('beta', 'call', 'c1')],
            'alpha:step:42/push' => [new ObjectReference('beta', 'call', 'c2'), new ObjectReference('beta', 'call', 'missing')],
            // Sixty calls the resolver names alike ("same-…"), read up to the limit asked.
            'alpha:step:42/sync' => \array_slice(array_map(static fn (int $i): ObjectReference => new ObjectReference('beta', 'call', 'same-'.$i), range(1, 60)), 0, $limit),
            'alpha:step:42/few' => array_map(static fn (int $i): ObjectReference => new ObjectReference('beta', 'call', 'same-'.$i), range(1, 3)),
            'alpha:run:boom' => throw new \RuntimeException('Beta is down.'),
            default => [],
        };
    }

    public function product(): string
    {
        return 'beta';
    }

    public function causedListUrl(string $cause): string
    {
        return '/beta/calls?cause='.$cause;
    }
}
