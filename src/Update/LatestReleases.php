<?php

declare(strict_types=1);

namespace Switchyard\Kit\Update;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The latest version each package published, read live from its GitHub repository's tags (the suite's packages
 * are not on Packagist). Nothing is cached: the general page asks for them once it is shown, on its own request.
 *
 * The tags come from the address `git ls-remote` reads, not from api.github.com, which answers 60 requests an hour
 * per address: a few displays of the page. The requests go out together.
 *
 * @internal
 */
final readonly class LatestReleases
{
    public function __construct(
        private ?HttpClientInterface $http,
        private bool $enabled = true,
        private float $timeout = 5.0,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function enabled(): bool
    {
        return $this->enabled && null !== $this->http;
    }

    /**
     * @param list<string> $packages Composer names, which are also their GitHub repositories ("sevj/fluxx")
     *
     * @return array<string, ?string> the latest version per package, null when unknown
     */
    public function latest(array $packages): array
    {
        $latest = array_fill_keys($packages, null);
        if (!$this->enabled || null === $this->http) {
            return $latest;
        }

        $responses = [];
        foreach ($packages as $package) {
            try {
                $responses[$package] = $this->http->request('GET', \sprintf('https://github.com/%s.git/info/refs', $package), [
                    'query' => ['service' => 'git-upload-pack'],
                    'headers' => ['User-Agent' => 'git/switchyard-kit'],
                    'timeout' => $this->timeout,
                    'max_duration' => $this->timeout,
                ]);
            } catch (\Throwable $exception) {
                $this->failed($package, $exception);
            }
        }

        foreach ($responses as $package => $response) {
            try {
                $latest[$package] = self::highest($response->getContent());
            } catch (\Throwable $exception) {
                $this->failed($package, $exception);
            }
        }

        return $latest;
    }

    /**
     * @param string $refs what Git's smart HTTP protocol answers: one reference per line, "<length><commit> refs/tags/v1.2.0"
     */
    public static function highest(string $refs): ?string
    {
        preg_match_all('#^[0-9a-f]+ refs/tags/(v?\d+\.\d+\.\d+)$#m', $refs, $tags);

        $highest = null;
        foreach ($tags[1] as $tag) {
            $version = PackageVersion::normalize($tag);
            if (null !== $version && (null === $highest || version_compare($version, $highest, '>'))) {
                $highest = $version;
            }
        }

        return $highest;
    }

    private function failed(string $package, \Throwable $exception): void
    {
        $this->logger?->notice('The latest version of {package} could not be read: {message}', ['package' => $package, 'message' => $exception->getMessage()]);
    }
}
