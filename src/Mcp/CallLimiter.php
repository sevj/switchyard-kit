<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

use Psr\Cache\CacheItemPoolInterface;

/**
 * How many tool calls a user makes in a minute, counted in the application's cache: an agent in a loop stops at the
 * limit instead of loading the database. Without a cache, nothing is counted.
 *
 * @internal
 */
final readonly class CallLimiter
{
    public function __construct(
        private ?CacheItemPoolInterface $cache,
        private int $perMinute = 60,
    ) {
    }

    /**
     * Counts one call.
     *
     * @return int|null the seconds to wait when the user is over the limit, null when the call may go
     */
    public function hit(string $user, ?int $now = null): ?int
    {
        if (null === $this->cache || $this->perMinute < 1) {
            return null;
        }
        $now ??= time();
        $minute = intdiv($now, 60);
        $item = $this->cache->getItem('switchyard_mcp.'.hash('xxh128', $user).'.'.$minute);
        $count = $item->isHit() && \is_int($item->get()) ? $item->get() : 0;
        if ($count >= $this->perMinute) {
            return ($minute + 1) * 60 - $now;
        }
        $item->set($count + 1);
        $item->expiresAfter(120);
        $this->cache->save($item);

        return null;
    }
}
