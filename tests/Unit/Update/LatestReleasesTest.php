<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit\Update;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Update\LatestReleases;
use Switchyard\Kit\Update\PackageVersion;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class LatestReleasesTest extends TestCase
{
    public function testTheLatestIsTheHighestPublishedVersionAndItIsKept(): void
    {
        $calls = 0;
        $http = new MockHttpClient(static function (string $method, string $url) use (&$calls): MockResponse {
            ++$calls;

            return str_contains($url, 'sevj/fluxx')
                ? new MockResponse((string) json_encode([['name' => 'v2.10.0'], ['name' => 'v2.9.1'], ['name' => 'v3.0.0-beta1'], ['name' => 'nightly']]))
                : new MockResponse('', ['http_code' => 500]);
        });
        $releases = new LatestReleases($http, new ArrayAdapter());

        $first = $releases->latest(['sevj/fluxx', 'sevj/headway']);
        $again = $releases->latest(['sevj/fluxx', 'sevj/headway']);

        self::assertSame(['sevj/fluxx' => '2.10.0', 'sevj/headway' => null], $first);
        self::assertSame($first, $again);
        self::assertSame(2, $calls, 'asked once per package: a version found and a failed check are both kept');
    }

    public function testWithoutAnHttpClientNothingIsChecked(): void
    {
        $releases = new LatestReleases(null, new ArrayAdapter());

        self::assertFalse($releases->enabled());
        self::assertSame(['sevj/fluxx' => null], $releases->latest(['sevj/fluxx']));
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
