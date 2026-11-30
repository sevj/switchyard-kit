<?php

declare(strict_types=1);

namespace Switchyard\Kit\Schema;

use Doctrine\DBAL\Connection;

/**
 * A change the schema comparison cannot make alone, because existing rows have to be converted (a text
 * date becoming a date column, an epoch becoming a date). It runs once per database: `switchyard:setup`
 * records it in `switchyard_schema_version`.
 *
 * `switchyard:setup` runs the steps first, then compares the tables with their definition. With
 * `--dump-sql` the comparison is worked out before any step has run, so it may repeat a step's type
 * change: harmless, the column already has that type when the migration reaches it. Name a table in
 * `$tables` only when its comparison would be wrong after the step, such as a table the step rebuilds;
 * the dump then leaves that table out of the comparison, foreign keys and indexes included.
 *
 * On a fresh install, where none of the product's tables exist yet, the steps are recorded without
 * running: the tables are created in their final form.
 */
final readonly class UpgradeStep
{
    /**
     * @param string                                 $name   stable and unique within the product, across all its providers (the record is
     *                                                        keyed by product and name), such as "0.7-utc-dates-monitoring"
     * @param list<string>                           $tables the tables `--dump-sql` leaves out of the comparison, usually none
     * @param \Closure(Connection): iterable<string> $sql    the statements, for the connection's platform
     */
    public function __construct(
        public string $name,
        public array $tables,
        public \Closure $sql,
    ) {
    }

    /**
     * @return list<string>
     */
    public function statements(Connection $connection): array
    {
        $statements = [];
        foreach (($this->sql)($connection) as $statement) {
            $statements[] = $statement;
        }

        return $statements;
    }
}
