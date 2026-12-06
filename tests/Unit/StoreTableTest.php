<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Switchyard\Kit\Partner\PartnerStore;
use Switchyard\Kit\User\UserStore;

final class StoreTableTest extends TestCase
{
    public function testATableFoundIsNotLookedForAgain(): void
    {
        $queries = new class extends AbstractLogger {
            public int $count = 0;

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if (str_starts_with((string) $message, 'Executing')) {
                    ++$this->count;
                }
            }
        };
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([new Middleware($queries)]));

        foreach ([new UserStore($connection), new PartnerStore($connection)] as $store) {
            $queries->count = 0;
            self::assertFalse($store->exists());
            self::assertSame(1, $queries->count, 'One query for one table, not the list of every table.');
            self::assertFalse($store->exists(), 'A missing table is looked for again: setup may create it.');
            $store->setup();
            self::assertTrue($store->exists());

            $queries->count = 0;
            self::assertTrue($store->exists());
            self::assertSame(0, $queries->count, 'The shell and the page both ask: the tables are listed once.');
        }
    }
}
