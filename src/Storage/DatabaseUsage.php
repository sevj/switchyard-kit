<?php

declare(strict_types=1);

namespace Switchyard\Kit\Storage;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;

/**
 * Measures a product's tables from the database's own statistics: no table is scanned on PostgreSQL or
 * MySQL (rows are the planner's estimate), SQLite counts its rows and reads its sizes from dbstat when
 * compiled in. Another platform gives the tables without figures.
 *
 * @internal
 */
final readonly class DatabaseUsage
{
    /**
     * @param list<string> $tables the product's tables, as its schema declares them
     */
    public function measure(Connection $connection, array $tables): StorageUsage
    {
        if ([] === $tables) {
            return new StorageUsage([]);
        }

        $platform = $connection->getDatabasePlatform();
        $found = match (true) {
            $platform instanceof PostgreSQLPlatform => $this->postgres($connection, $tables),
            $platform instanceof AbstractMySQLPlatform => $this->mysql($connection, $tables),
            $platform instanceof SQLitePlatform => $this->sqlite($connection, $tables),
            default => $this->other($connection, $tables),
        };

        usort($found, static fn (TableUsage $a, TableUsage $b): int => [$b->bytes ?? -1, $b->rows ?? -1, $a->name] <=> [$a->bytes ?? -1, $a->rows ?? -1, $b->name]);
        $names = array_map(static fn (TableUsage $table): string => $table->name, $found);

        return new StorageUsage($found, array_values(array_diff($tables, $names)));
    }

    /**
     * @param list<string> $tables
     *
     * @return list<TableUsage>
     */
    private function postgres(Connection $connection, array $tables): array
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT c.relname AS name, c.reltuples AS estimate, pg_total_relation_size(c.oid) AS bytes FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE c.relkind IN (\'r\', \'p\') AND n.nspname = ANY (current_schemas(false)) AND c.relname IN (?)',
            [$tables],
            [ArrayParameterType::STRING],
        );

        // reltuples is -1 until the table is first analyzed or vacuumed.
        return array_map(static fn (array $row): TableUsage => new TableUsage(self::string($row['name']), self::int($row['estimate'], 0), self::int($row['bytes'])), $rows);
    }

    /**
     * @param list<string> $tables
     *
     * @return list<TableUsage>
     */
    private function mysql(Connection $connection, array $tables): array
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT TABLE_NAME AS name, TABLE_ROWS AS estimate, DATA_LENGTH + INDEX_LENGTH AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?)',
            [$tables],
            [ArrayParameterType::STRING],
        );

        return array_map(static fn (array $row): TableUsage => new TableUsage(self::string($row['name']), self::int($row['estimate']), self::int($row['bytes'])), $rows);
    }

    /**
     * @param list<string> $tables
     *
     * @return list<TableUsage>
     */
    private function sqlite(Connection $connection, array $tables): array
    {
        $present = $connection->fetchFirstColumn('SELECT name FROM sqlite_master WHERE type = \'table\' AND name IN (?)', [$tables], [ArrayParameterType::STRING]);

        try {
            $sizes = $connection->fetchAllKeyValue('SELECT name, SUM(pgsize) FROM dbstat WHERE name IN (?) GROUP BY name', [$tables], [ArrayParameterType::STRING]);
        } catch (\Throwable) {
            $sizes = [];
        }

        $usage = [];
        foreach ($present as $name) {
            $name = self::string($name);
            $count = $connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s', $connection->getDatabasePlatform()->quoteSingleIdentifier($name)));
            $usage[] = new TableUsage($name, self::int($count), self::int($sizes[$name] ?? null));
        }

        return $usage;
    }

    /**
     * @param list<string> $tables
     *
     * @return list<TableUsage>
     */
    private function other(Connection $connection, array $tables): array
    {
        $present = array_map('strtolower', $connection->createSchemaManager()->listTableNames());

        return array_values(array_map(
            static fn (string $name): TableUsage => new TableUsage($name, null, null),
            array_filter($tables, static fn (string $name): bool => \in_array(strtolower($name), $present, true)),
        ));
    }

    private static function int(mixed $value, ?int $min = null): ?int
    {
        if (!is_numeric($value)) {
            return null;
        }
        $value = (int) $value;

        return null !== $min && $value < $min ? null : $value;
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
