<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Switchyard\Kit\Doctrine\UtcDateTimeImmutableType;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Schema\DbalSchemaProvider;
use Switchyard\Kit\Schema\LiveSchema;
use Switchyard\Kit\Schema\SchemaHealth;
use Switchyard\Kit\Schema\UpgradeStep;

final class DbalSchemaProviderTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        UtcDateTimeImmutableType::register();
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    public function testCreatesTheMissingTablesThenHasNothingLeft(): void
    {
        $provider = new DemoSchema($this->connection);

        self::assertSame(['demo_run', 'demo_step'], $provider->tables());
        self::assertNotSame([], $provider->pendingSql());

        $provider->apply();

        self::assertTrue($this->connection->createSchemaManager()->tablesExist(['demo_run', 'demo_step']));
        self::assertSame([], $provider->pendingSql(), 'A UTC date column matches the introspected one.');
    }

    public function testIgnoresTheSchemaFilterThatHidesItsTablesFromMigrations(): void
    {
        $this->connection->getConfiguration()->setSchemaAssetsFilter(static fn (string|\Doctrine\DBAL\Schema\AbstractAsset $asset): bool => !str_starts_with(\is_string($asset) ? $asset : $asset->getName(), 'demo_'));
        $provider = new DemoSchema($this->connection, steps: true);

        $provider->apply();

        self::assertSame([], $provider->pendingSql(), 'Its own tables are seen through the filter.');
        self::assertSame([], $provider->apply(), 'A second run finds nothing to do.');
        self::assertFalse(($this->connection->getConfiguration()->getSchemaAssetsFilter())('demo_run'), 'The application keeps its filter.');
    }

    public function testAltersATableToItsNewDefinition(): void
    {
        new DemoSchema($this->connection)->apply();

        $next = new DemoSchema($this->connection, withNote: true);
        $sql = $next->pendingSql();

        self::assertCount(1, array_filter($sql, static fn (string $statement): bool => str_contains($statement, 'note')));
        $next->apply();
        self::assertSame([], $next->pendingSql());
    }

    public function testOnAFreshInstallTheStepsAreRecordedWithoutRunning(): void
    {
        $provider = new DemoSchema($this->connection, steps: true);

        $provider->apply();

        self::assertSame(['convert-dates'], $this->recorded());
        self::assertSame(0, $this->runs(), 'The step did not run.');
        self::assertSame([], $provider->pendingSql());
    }

    public function testOnAnExistingInstallAStepRunsOnceBeforeTheComparison(): void
    {
        // The previous version kept its dates as text.
        $this->connection->executeStatement('CREATE TABLE demo_run (id INTEGER NOT NULL, started_at VARCHAR(19) NOT NULL, PRIMARY KEY (id))');
        $this->connection->executeStatement("INSERT INTO demo_run (id, started_at) VALUES (1, '2026-11-30 10:00:00')");

        $provider = new DemoSchema($this->connection, steps: true);
        $dump = $provider->pendingSql();

        self::assertContains('INSERT INTO demo_run (id, started_at) VALUES (99, CURRENT_TIMESTAMP)', $dump);
        self::assertSame([], array_filter($dump, static fn (string $statement): bool => str_contains($statement, 'demo_run') && str_contains($statement, 'ALTER')), 'The table the step handles is left out of the dump\'s comparison.');

        $provider->apply();
        $provider->apply();

        self::assertSame(['convert-dates'], $this->recorded());
        self::assertSame(2, $this->runs(), 'The step ran once.');
        self::assertSame([], $provider->pendingSql());
    }

    public function testCountsFromOneSharedReadWhatPendingSqlWouldGive(): void
    {
        $this->connection->getConfiguration()->setSchemaAssetsFilter(static fn (string|\Doctrine\DBAL\Schema\AbstractAsset $asset): bool => !str_starts_with(\is_string($asset) ? $asset : $asset->getName(), 'demo_'));
        $count = static fn (DemoSchema $provider, Connection $connection): int => $provider->pendingCount(new LiveSchema($connection));

        $fresh = new DemoSchema($this->connection, steps: true);
        self::assertSame(\count($fresh->pendingSql()), $count($fresh, $this->connection), 'Nothing exists yet.');

        $fresh->apply();
        self::assertSame(0, $count($fresh, $this->connection), 'Up to date, its tables seen through the filter.');

        $next = new DemoSchema($this->connection, withNote: true, steps: true);
        self::assertSame(\count($next->pendingSql()), $count($next, $this->connection), 'A column to add.');
        self::assertGreaterThan(0, $count($next, $this->connection));
    }

    public function testTwoConnectionsToOneDatabaseShareItsRead(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'kit');
        $reads = new class extends AbstractLogger {
            public int $count = 0;

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if (\is_string($context['sql'] ?? null) && str_contains($context['sql'], 'sqlite_master')) {
                    ++$this->count;
                }
            }
        };
        $connect = static fn (): Connection => DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file], new Configuration()->setMiddlewares([new Middleware($reads)]));
        try {
            $hosts = new DemoSchema($connect(), steps: true);
            $hosts->apply();
            $own = new DemoSchema($connect(), steps: true);
            $reads->count = 0;

            self::assertSame(HealthStatus::Ok, iterator_to_array(new SchemaHealth([$hosts, $own], [])->checks(), false)[0]->status);
            $once = $reads->count;

            $reads->count = 0;
            new DemoSchema($connect(), steps: true)->pendingCount(new LiveSchema($connect()));
            self::assertSame($reads->count, $once, 'The second connection reads nothing of its own.');
        } finally {
            @unlink($file);
        }
    }

    public function testTheUtcTypeWritesAndReadsInUtcWhateverPhpsZone(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');

        try {
            $type = Type::getType(UtcDateTimeImmutableType::NAME);
            $platform = $this->connection->getDatabasePlatform();

            self::assertSame('2026-11-30 09:00:00', $type->convertToDatabaseValue(new \DateTimeImmutable('2026-11-30 10:00:00'), $platform));

            $read = $type->convertToPHPValue('2026-11-30 09:00:00', $platform);
            self::assertInstanceOf(\DateTimeImmutable::class, $read);
            self::assertSame('2026-11-30T09:00:00+00:00', $read->format(\DATE_ATOM));
            $precise = $type->convertToPHPValue('2026-11-30 09:00:00.123456', $platform);
            self::assertInstanceOf(\DateTimeImmutable::class, $precise);
            self::assertSame('2026-11-30T09:00:00.123+00:00', $precise->format('Y-m-d\TH:i:s.vP'));
            self::assertNull($type->convertToPHPValue(null, $platform));
        } finally {
            date_default_timezone_set($zone);
        }
    }

    private function runs(): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM demo_run');
        self::assertIsNumeric($count);

        return (int) $count;
    }

    /**
     * @return list<string>
     */
    private function recorded(): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn('SELECT step FROM '.DbalSchemaProvider::VERSION_TABLE." WHERE product = 'demo'");
    }
}

final class DemoSchema extends DbalSchemaProvider
{
    public function __construct(Connection $connection, private readonly bool $withNote = false, private readonly bool $steps = false)
    {
        parent::__construct($connection);
    }

    public function product(): string
    {
        return 'demo';
    }

    protected function define(Schema $schema): void
    {
        $run = $schema->createTable('demo_run');
        $run->addColumn('id', Types::INTEGER, ['autoincrement' => true]); // SQLite reads an integer primary key back as autoincremented
        $run->addColumn('started_at', UtcDateTimeImmutableType::NAME);
        $run->setPrimaryKey(['id']);

        $step = $schema->createTable('demo_step');
        $step->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $step->addColumn('run_id', Types::INTEGER);
        $step->addColumn('report', Types::JSON, ['notnull' => false]);
        if ($this->withNote) {
            $step->addColumn('note', Types::TEXT, ['notnull' => false]);
        }
        $step->setPrimaryKey(['id']);
        $step->addForeignKeyConstraint('demo_run', ['run_id'], ['id']);
    }

    protected function upgradeSteps(): array
    {
        if (!$this->steps) {
            return [];
        }

        // Stands for a conversion: it leaves a mark so the test sees whether and how often it ran.
        return [new UpgradeStep('convert-dates', ['demo_run'], static fn (): array => ['INSERT INTO demo_run (id, started_at) VALUES (99, CURRENT_TIMESTAMP)'])];
    }
}
