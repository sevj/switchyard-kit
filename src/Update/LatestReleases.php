<?php

declare(strict_types=1);

namespace Switchyard\Kit\Update;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The latest version each package published, read from its GitHub repository's tags (the suite's packages
 * are not on Packagist). Kept in the cache: a found version for the configured time, a failed check for an
 * hour, so the general page never waits on GitHub more than once in a while. The requests go out together.
 *
 * @internal
 */
final readonly class LatestReleases
{
    private const int RETRY_AFTER_FAILURE = 3600;

    public function __construct(
        private ?HttpClientInterface $http,
        private ?CacheItemPoolInterface $cache,
        private bool $enabled = true,
        private int $ttl = 43200,
        private float $timeout = 3.0,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function enabled(): bool
    {
        return $this->enabled && null !== $this->http && null !== $this->cache;
    }

    /**
     * @param list<string> $packages Composer names, which are also their GitHub repositories ("sevj/fluxx")
     *
     * @return array<string, ?string> the latest version per package, null when unknown
     */
    public function latest(array $packages): array
    {
        if (!$this->enabled() || null === $this->http || null === $this->cache) {
            return array_fill_keys($packages, null);
        }

        $latest = [];
        $items = [];
        foreach ($packages as $package) {
            $item = $this->cache->getItem('switchyard_latest_'.hash('xxh3', $package));
            if ($item->isHit()) {
                $value = $item->get();
                $latest[$package] = \is_string($value) && '' !== $value ? $value : null;
            } else {
                $items[$package] = $item;
            }
        }

        $responses = [];
        foreach ($items as $package => $item) {
            try {
                $responses[$package] = $this->http->request('GET', \sprintf('https://api.github.com/repos/%s/tags', $package), [
                    'query' => ['per_page' => 100],
                    'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'switchyard-kit'],
                    'timeout' => $this->timeout,
                    'max_duration' => $this->timeout * 2,
                ]);
            } catch (\Throwable $exception) {
                $responses[$package] = $exception;
            }
        }

        foreach ($items as $package => $item) {
            $found = null;
            try {
                $response = $responses[$package];
                if ($response instanceof \Throwable) {
                    throw $response;
                }
                $found = self::highest($response->toArray());
            } catch (\Throwable $exception) {
                $this->logger?->notice('The latest version of {package} could not be read: {message}', ['package' => $package, 'message' => $exception->getMessage()]);
            }
            $item->set($found ?? '')->expiresAfter(null === $found ? self::RETRY_AFTER_FAILURE : $this->ttl);
            $this->cache->saveDeferred($item);
            $latest[$package] = $found;
        }
        if ([] !== $items) {
            $this->cache->commit();
        }

        return $latest;
    }

    /**
     * @param array<mixed> $tags GitHub's list of tags
     */
    public static function highest(array $tags): ?string
    {
        $highest = null;
        foreach ($tags as $tag) {
            $name = \is_array($tag) && \is_string($tag['name'] ?? null) ? $tag['name'] : '';
            $version = PackageVersion::normalize($name);
            if (null !== $version && (null === $highest || version_compare($version, $highest, '>'))) {
                $highest = $version;
            }
        }

        return $highest;
    }
}
