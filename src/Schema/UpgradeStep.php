<?php

declare(strict_types=1);

namespace Switchyard\Kit\Schema;

use Doctrine\DBAL\Connection;

/**
 * A change the schema comparison cannot make alone, because existing rows have to be converted (a text
 * date becoming a date column, an epoch becoming a date). It runs once per database: `switchyard:setup`
 * records it in `switchyard_schema_version`.
 *
 * A step brings the tables it names to their definition. On a fresh install, where none of the product's
 * tables exist yet, the steps are recorded without running: the tables are created in their final form.
 */
final readonly class UpgradeStep
{
    /**
     * @param string                                 $name   stable and unique within the product, such as "0.7-utc-dates"
     * @param list<string>                           $tables the tables it changes: `--dump-sql` leaves them out of the comparison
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
