<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Schema\SchemaHealth;
use Switchyard\Kit\Schema\SchemaProviderInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class SchemaHealthTest extends TestCase
{
    public function testTheSchemaIsReadAgainOnlyWhenThePackagesChange(): void
    {
        $installed = (string) tempnam(sys_get_temp_dir(), 'installed');
        try {
            $provider = new CountingSchema();
            $cache = new ArrayAdapter();
            $health = new SchemaHealth([$provider], [], $cache, debug: false, installed: $installed);

            iterator_to_array($health->checks(), false);
            iterator_to_array($health->checks(), false);
            self::assertSame(1, $provider->reads, 'Read once for the installed packages.');

            touch($installed, time() + 60);
            clearstatcache();
            iterator_to_array($health->checks(), false);
            self::assertSame(2, $provider->reads, 'A composer install, a deploy: read again.');

            $health->forget();
            iterator_to_array($health->checks(), false);
            self::assertSame(3, $provider->reads, 'switchyard:setup forgets it.');
        } finally {
            @unlink($installed);
        }
    }

    public function testInDebugModeTheAnswerIsKeptFiveMinutesWhateverIsInstalled(): void
    {
        $provider = new CountingSchema();
        $health = new SchemaHealth([$provider], [], new ArrayAdapter(), debug: true, installed: '/nowhere/installed.php');

        iterator_to_array($health->checks(), false);
        iterator_to_array($health->checks(), false);
        self::assertSame(1, $provider->reads);
    }
}

final class CountingSchema implements SchemaProviderInterface
{
    public int $reads = 0;

    public function product(): string
    {
        return 'alpha';
    }

    public function connection(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    public function tables(): array
    {
        return [];
    }

    public function pendingSql(): array
    {
        ++$this->reads;

        return [];
    }

    public function apply(): array
    {
        return [];
    }
}
