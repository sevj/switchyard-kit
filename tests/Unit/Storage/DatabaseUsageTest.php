<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit\Storage;

use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Storage\DatabaseUsage;

final class DatabaseUsageTest extends TestCase
{
    public function testItMeasuresTheDeclaredTablesLargestFirstAndNamesTheMissingOnes(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE fx_run (id INTEGER PRIMARY KEY, name TEXT)');
        $connection->executeStatement('CREATE TABLE fx_step (id INTEGER PRIMARY KEY)');
        $connection->executeStatement('CREATE TABLE other_table (id INTEGER PRIMARY KEY)');
        for ($i = 0; $i < 30; ++$i) {
            $connection->insert('fx_run', ['name' => str_repeat('x', 200)]);
        }
        $connection->insert('fx_step', ['id' => 1]);

        $usage = (new DatabaseUsage())->measure($connection, ['fx_step', 'fx_run', 'fx_lock']);

        self::assertSame(2, $usage->count(), 'only the product\'s own tables');
        self::assertSame(['fx_lock'], $usage->missing);
        self::assertSame(31, $usage->rows());
        $largest = $usage->largest(1)[0];
        self::assertSame('fx_run', $largest->name);
        self::assertSame(30, $largest->rows);
    }

    public function testAProductWithoutTablesTakesNothing(): void
    {
        $usage = (new DatabaseUsage())->measure(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), []);

        self::assertSame(0, $usage->count());
        self::assertNull($usage->bytes());
        self::assertNull($usage->rows());
    }
}
