<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit\Update;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Update\LatestReleases;
use Switchyard\Kit\Update\PackageVersion;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class LatestReleasesTest extends TestCase
{
    public function testTheLatestIsTheHighestPublishedVersionReadEachTime(): void
    {
        $urls = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return str_contains($url, 'sevj/fluxx')
                ? new MockResponse(self::refs(['HEAD', 'refs/heads/v9.0.0', 'refs/tags/v2.10.0', 'refs/tags/v2.9.1', 'refs/tags/v2.9.1^{}', 'refs/tags/v3.0.0-beta1', 'refs/tags/nightly']))
                : new MockResponse('', ['http_code' => 500]);
        });
        $releases = new LatestReleases($http);

        self::assertSame(['sevj/fluxx' => '2.10.0', 'sevj/headway' => null], $releases->latest(['sevj/fluxx', 'sevj/headway']));
        $releases->latest(['sevj/fluxx']);
        self::assertSame([
            'https://github.com/sevj/fluxx.git/info/refs?service=git-upload-pack',
            'https://github.com/sevj/headway.git/info/refs?service=git-upload-pack',
            'https://github.com/sevj/fluxx.git/info/refs?service=git-upload-pack',
        ], $urls, 'nothing is kept');
    }

    public function testWithoutAnHttpClientNothingIsChecked(): void
    {
        $releases = new LatestReleases(null);

        self::assertFalse($releases->enabled());
        self::assertSame(['sevj/fluxx' => null], $releases->latest(['sevj/fluxx']));
    }

    /**
     * @param list<string> $names
     */
    private static function refs(array $names): string
    {
        $line = static fn (string $text): string => \sprintf('%04x%s', \strlen($text) + 4, $text);
        $refs = $line("# service=git-upload-pack\n").'0000';
        foreach ($names as $i => $name) {
            $refs .= $line(str_repeat('a1', 20).' '.$name.(0 === $i ? "\0multi_ack side-band-64k" : '')."\n");
        }

        return $refs.'0000';
    }

    public function testAnUpdateIsOnlyOfferedForAPublishedVersionBehind(): void
    {
        self::assertTrue(new PackageVersion('sevj/fluxx', 'v2.7.0', 'abc1234', '2.10.0', '')->updateAvailable());
        self::assertFalse(new PackageVersion('sevj/fluxx', '2.10.0', 'abc1234', '2.10.0', '')->updateAvailable());
        $branch = new PackageVersion('sevj/fluxx', 'dev-feature/ajustements', '0ec4abb', '2.10.0', '');
        self::assertFalse($branch->updateAvailable());
        self::assertSame('feature/ajustements', $branch->branch());
    }
}
