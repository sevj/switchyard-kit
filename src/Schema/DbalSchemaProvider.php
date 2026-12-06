<?php

declare(strict_types=1);

namespace Switchyard\Kit\Schema;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Switchyard\Kit\Doctrine\UtcDateTimeImmutableType;

/**
 * A product's tables through Doctrine DBAL: the product describes its tables as they should be now and
 * lists its upgrade steps; this class works out what to run.
 *
 * - The steps not yet recorded in `switchyard_schema_version` run first (on a fresh install they are
 *   only recorded).
 * - Then the comparison: missing tables are created, existing ones altered to match. Tables the product
 *   no longer defines are never dropped.
 */
abstract class DbalSchemaProvider implements SchemaProviderInterface
{
    public const string VERSION_TABLE = 'switchyard_schema_version';

    private ?Schema $definition = null;

    public function __construct(private readonly Connection $connection)
    {
        // A provider also works outside the kernel (tests, scripts), where the bundle did not register it.
        UtcDateTimeImmutableType::register();
    }

    /**
     * Adds the product's tables to the schema, as they should be in this version. A product whose tables
     * come ready-made (Doctrine ORM's SchemaTool) overrides schema() instead.
     */
    protected function define(Schema $schema): void
    {
    }

    /**
     * The product's tables as they should be in this version: by default, the ones define() adds.
     */
    protected function schema(): Schema
    {
        $schema = new Schema();
        $this->define($schema);

        return $schema;
    }

    /**
     * @return list<UpgradeStep> in the order they run
     */
    protected function upgradeSteps(): array
    {
        return [];
    }

    final public function connection(): Connection
    {
        return $this->connection;
    }

    final public function tables(): array
    {
        return array_map(static fn (Table $table): string => $table->getName(), $this->definition()->getTables());
    }

    final public function pendingSql(): array
    {
        return $this->unfiltered($this->computePendingSql(...));
    }

    /**
     * How many statements pendingSql() would give, compared with a read of the database shared with the other
     * products. When a step is still to run, it asks pendingSql() itself: the count then depends on the step.
     *
     * @internal for SchemaHealth
     */
    final public function pendingCount(LiveSchema $live): int
    {
        $applied = $live->steps($this->product());
        foreach ($this->upgradeSteps() as $step) {
            if (!\in_array($step->name, $applied, true)) {
                return \count($this->pendingSql());
            }
        }

        $database = $live->schema();
        $platform = $this->connection->getDatabasePlatform();
        $comparator = $this->connection->createSchemaManager()->createComparator();
        $missing = [];
        $count = 0;
        foreach ($this->definition()->getTables() as $table) {
            if (!$database->hasTable($table->getName())) {
                $missing[] = $table;
                continue;
            }

            $diff = $comparator->compareTables($database->getTable($table->getName()), $table);
            if (!$diff->isEmpty()) {
                $count += \count($platform->getAlterTableSQL($diff));
            }
        }

        return $count + ([] === $missing ? 0 : \count($platform->getCreateTablesSQL($missing)));
    }

    final public function apply(): array
    {
        return $this->unfiltered($this->doApply(...));
    }

    /**
     * @return list<string>
     */
    private function computePendingSql(): array
    {
        [$run, $record] = $this->pendingSteps();
        $sql = [];
        $compared = [];

        if ([] !== $run || [] !== $record) {
            $sql = $this->versionTableSql();
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach ($run as $step) {
            $sql = [...$sql, ...$step->statements($this->connection), $this->recordSql($step, $now)];
            // The step brings these tables to their definition: comparing them now would undo or repeat it.
            $compared = [...$compared, ...$step->tables];
        }
        foreach ($record as $step) {
            $sql[] = $this->recordSql($step, $now);
        }

        return [...$sql, ...$this->comparisonSql($compared)];
    }

    /**
     * @return list<string>
     */
    private function doApply(): array
    {
        [$run, $record] = $this->pendingSteps();
        $ran = [];

        if ([] !== $run || [] !== $record) {
            $ran = $this->execute($this->versionTableSql());
        }

        foreach ($run as $step) {
            $statements = [...$step->statements($this->connection), $this->recordSql($step, new \DateTimeImmutable('now', new \DateTimeZone('UTC')))];
            // MySQL and MariaDB commit on every ALTER TABLE: a transaction there would fail on its commit.
            if ($this->transactionalDdl()) {
                $this->connection->transactional(function () use ($statements): void {
                    $this->execute($statements);
                });
            } else {
                $this->execute($statements);
            }
            $ran = [...$ran, ...$statements];
        }
        foreach ($record as $step) {
            $ran = [...$ran, ...$this->execute([$this->recordSql($step, new \DateTimeImmutable('now', new \DateTimeZone('UTC')))])];
        }

        // Compared after the steps, against what they left.
        return [...$ran, ...$this->execute($this->comparisonSql([]))];
    }

    /**
     * @return array{list<UpgradeStep>, list<UpgradeStep>} the steps to run, and those to only record (fresh install)
     */
    private function pendingSteps(): array
    {
        $steps = $this->upgradeSteps();
        if ([] === $steps) {
            return [[], []];
        }

        $applied = $this->appliedSteps();
        $pending = array_values(array_filter($steps, static fn (UpgradeStep $step): bool => !\in_array($step->name, $applied, true)));
        if ([] === $pending) {
            return [[], []];
        }

        $manager = $this->connection->createSchemaManager();
        foreach ($this->tables() as $table) {
            if ($manager->tablesExist([$table])) {
                return [$pending, []];
            }
        }

        return [[], $pending];
    }

    /**
     * @return list<string>
     */
    private function appliedSteps(): array
    {
        if (!$this->connection->createSchemaManager()->tablesExist([self::VERSION_TABLE])) {
            return [];
        }

        return array_map(
            static fn (mixed $step): string => \is_scalar($step) ? (string) $step : '',
            $this->connection->fetchFirstColumn(\sprintf('SELECT step FROM %s WHERE product = ?', self::VERSION_TABLE), [$this->product()]),
        );
    }

    /**
     * @return list<string>
     */
    private function versionTableSql(): array
    {
        if ($this->connection->createSchemaManager()->tablesExist([self::VERSION_TABLE])) {
            return [];
        }

        $schema = new Schema();
        $table = $schema->createTable(self::VERSION_TABLE);
        $table->addColumn('product', Types::STRING, ['length' => 64]);
        $table->addColumn('step', Types::STRING, ['length' => 190]);
        $table->addColumn('applied_at', Types::DATETIME_IMMUTABLE);
        $table->setPrimaryKey(['product', 'step']);

        return $this->connection->getDatabasePlatform()->getCreateTablesSQL($schema->getTables());
    }

    private function recordSql(UpgradeStep $step, \DateTimeImmutable $now): string
    {
        $platform = $this->connection->getDatabasePlatform();

        return \sprintf(
            'INSERT INTO %s (product, step, applied_at) VALUES (%s, %s, %s)',
            self::VERSION_TABLE,
            $this->connection->quote($this->product()),
            $this->connection->quote($step->name),
            $this->connection->quote($now->format($platform->getDateTimeFormatString())),
        );
    }

    /**
     * @param list<string> $skipped tables left out of the comparison
     *
     * @return list<string>
     */
    private function comparisonSql(array $skipped): array
    {
        $manager = $this->connection->createSchemaManager();
        $platform = $this->connection->getDatabasePlatform();
        $comparator = $manager->createComparator();
        $missing = [];
        $sql = [];

        foreach ($this->definition()->getTables() as $table) {
            if (\in_array($table->getName(), $skipped, true)) {
                continue;
            }
            if (!$manager->tablesExist([$table->getName()])) {
                $missing[] = $table;
                continue;
            }

            $diff = $comparator->compareTables($manager->introspectTable($table->getName()), $table);
            if (!$diff->isEmpty()) {
                $sql = [...$sql, ...$platform->getAlterTableSQL($diff)];
            }
        }

        // Missing tables first, foreign keys after every table: an altered table may point at a new one.
        return [...([] === $missing ? [] : $platform->getCreateTablesSQL($missing)), ...$sql];
    }

    /**
     * @param list<string> $statements
     *
     * @return list<string>
     */
    private function execute(array $statements): array
    {
        foreach ($statements as $statement) {
            $this->connection->executeStatement($statement);
        }

        return $statements;
    }

    /**
     * Runs without the application's schema assets filter (`doctrine.dbal.schema_filter`): a filter that keeps
     * the product's tables out of `doctrine:migrations:diff` would hide them from this provider too, which would
     * then create them again.
     *
     * @param \Closure(): list<string> $work
     *
     * @return list<string>
     */
    private function unfiltered(\Closure $work): array
    {
        $configuration = $this->connection->getConfiguration();
        $filter = $configuration->getSchemaAssetsFilter();
        $configuration->setSchemaAssetsFilter(static fn (): bool => true);

        try {
            return $work();
        } finally {
            $configuration->setSchemaAssetsFilter($filter);
        }
    }

    private function transactionalDdl(): bool
    {
        $platform = $this->connection->getDatabasePlatform();

        return $platform instanceof PostgreSQLPlatform || $platform instanceof SQLitePlatform;
    }

    private function definition(): Schema
    {
        if (null === $this->definition) {
            $this->definition = $this->schema();
        }

        return $this->definition;
    }
}
