<?php

declare(strict_types=1);

namespace Switchyard\Kit\Suite;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Kernel;

/**
 * What the products share, shown once in the suite's block of the general page instead of in each product's:
 * the application (PHP, Symfony, environment, disk) and the database the products are installed on.
 *
 * @internal
 */
final readonly class HostFacts
{
    /** A folder is measured up to this many files, then shown as "more than". */
    private const int MAX_FILES = 20000;

    public function __construct(
        private string $environment,
        private bool $debug,
        private string $projectDir,
        private string $cacheDir,
        private string $logsDir,
        private ?Connection $connection = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return array{php: string, opcache: bool, symfony: string, environment: string, debug: bool, disk_free: ?int, disk_total: ?int, cache: array{bytes: int, partial: bool}, logs: array{bytes: int, partial: bool}}
     */
    public function application(): array
    {
        $free = @disk_free_space($this->projectDir);
        $total = @disk_total_space($this->projectDir);

        return [
            'php' => \PHP_VERSION,
            'opcache' => \function_exists('opcache_get_status') && \is_array(@opcache_get_status(false)),
            'symfony' => Kernel::VERSION,
            'environment' => $this->environment,
            'debug' => $this->debug,
            'disk_free' => false === $free ? null : (int) $free,
            'disk_total' => false === $total ? null : (int) $total,
            'cache' => self::folder($this->cacheDir),
            'logs' => self::folder($this->logsDir),
        ];
    }

    /**
     * @return ?array{platform: string, version: ?string, name: ?string, bytes: ?int}
     */
    public function database(): ?array
    {
        if (null === $this->connection) {
            return null;
        }

        try {
            $platform = $this->connection->getDatabasePlatform();
            $name = $this->connection->getDatabase();

            return [
                'platform' => match (true) {
                    $platform instanceof PostgreSQLPlatform => 'PostgreSQL',
                    $platform instanceof AbstractMySQLPlatform => 'MySQL / MariaDB',
                    $platform instanceof SQLitePlatform => 'SQLite',
                    default => (new \ReflectionClass($platform))->getShortName(),
                },
                'version' => self::serverVersion($this->connection),
                'name' => null === $name ? null : basename($name),
                'bytes' => $this->size($platform),
            ];
        } catch (\Throwable $exception) {
            $this->logger?->warning('The database could not be described for the general page: {message}', ['message' => $exception->getMessage()]);

            return null;
        }
    }

    private static function serverVersion(Connection $connection): ?string
    {
        try {
            $version = $connection->getServerVersion();
        } catch (\Throwable) {
            return null;
        }

        return 1 === preg_match('/\d+(\.\d+)+/', $version, $match) ? $match[0] : $version;
    }

    private function size(object $platform): ?int
    {
        if (null === $this->connection) {
            return null;
        }

        try {
            $bytes = match (true) {
                $platform instanceof PostgreSQLPlatform => $this->connection->fetchOne('SELECT pg_database_size(current_database())'),
                $platform instanceof AbstractMySQLPlatform => $this->connection->fetchOne('SELECT SUM(DATA_LENGTH + INDEX_LENGTH) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'),
                $platform instanceof SQLitePlatform => $this->connection->fetchOne('SELECT page_count * page_size FROM pragma_page_count(), pragma_page_size()'),
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }

        return is_numeric($bytes) ? (int) $bytes : null;
    }

    /**
     * @return array{bytes: int, partial: bool}
     */
    private static function folder(string $path): array
    {
        if (!is_dir($path)) {
            return ['bytes' => 0, 'partial' => false];
        }

        $bytes = 0;
        $files = 0;
        try {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }
                if (++$files > self::MAX_FILES) {
                    return ['bytes' => $bytes, 'partial' => true];
                }
                $bytes += (int) $file->getSize();
            }
        } catch (\Throwable) {
            return ['bytes' => $bytes, 'partial' => true];
        }

        return ['bytes' => $bytes, 'partial' => false];
    }
}
