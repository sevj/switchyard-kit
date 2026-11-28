<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\SwitchyardKitBundle;

final class VersionTest extends TestCase
{
    public function testTheVersionIsTheChangelogsLatestRelease(): void
    {
        $changelog = (string) file_get_contents(\dirname(__DIR__, 2).'/CHANGELOG.md');

        self::assertSame(1, preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $latest));
        self::assertSame($latest[1] ?? null, SwitchyardKitBundle::VERSION);
    }
}
