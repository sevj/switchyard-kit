<?php

declare(strict_types=1);

namespace Switchyard\Kit\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;

/**
 * Whether one table exists, in one query.
 *
 * The schema manager's tablesExist() lists every table of the schema in four queries. On a host that boots the
 * kernel for each request, as php -S or php-fpm do, a store asked on every page would pay that on every page.
 *
 * @internal
 */
final class TableLookup
{
    public static function exists(Connection $connection, string $table): bool
    {
        $platform = $connection->getDatabasePlatform();
        $sql = match (true) {
            // to_regclass follows the search path, as an unqualified query on the table would.
            $platform instanceof PostgreSQLPlatform => 'SELECT CASE WHEN to_regclass(?) IS NULL THEN 0 ELSE 1 END',
            $platform instanceof AbstractMySQLPlatform => 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            $platform instanceof SQLitePlatform => "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?",
            default => null,
        };
        if (null === $sql) {
            return $connection->createSchemaManager()->tablesExist([$table]);
        }

        $found = $connection->fetchOne($sql, [$table]);

        return is_numeric($found) && (int) $found > 0;
    }
}
