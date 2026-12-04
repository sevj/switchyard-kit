<?php

declare(strict_types=1);

namespace Switchyard\Kit\Storage;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Switchyard\Kit\Schema\SchemaProviderInterface;

/**
 * What each product takes in the database, for its block of the general page. A product's tables are those
 * its schema providers declare (switchyard.schema), on their connections; a product without one yet gets the
 * tables named after it ("fluxx_…") on the default connection.
 *
 * @internal
 */
final readonly class ProductStorage
{
    /**
     * @param iterable<SchemaProviderInterface> $schemas
     */
    public function __construct(
        private ?Connection $connection,
        private iterable $schemas = [],
        private DatabaseUsage $usage = new DatabaseUsage(),
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param list<string> $products the ids of the blocks
     *
     * @return array<string, StorageUsage> per product with tables
     */
    public function all(array $products): array
    {
        $declared = [];
        $owned = [];
        foreach ($this->schemas as $schema) {
            $product = $schema->product();
            if (!\in_array($product, $products, true)) {
                continue;
            }
            $declared[$product] = true;
            try {
                $owned[] = [$product, $schema->connection(), $schema->tables()];
            } catch (\Throwable $exception) {
                $this->logger?->warning('The tables of {product} could not be measured: {message}', ['product' => $product, 'message' => $exception->getMessage()]);
            }
        }

        $owned = [...$owned, ...$this->guessed(array_values(array_filter($products, static fn (string $product): bool => !isset($declared[$product]))))];

        return array_filter($this->measure($owned), static fn (StorageUsage $measured): bool => $measured->count() > 0 || [] !== $measured->missing);
    }

    /**
     * The products' tables measured together, once per connection.
     *
     * @param list<array{string, Connection, list<string>}> $owned each product with a connection and its tables there
     *
     * @return array<string, StorageUsage>
     */
    private function measure(array $owned): array
    {
        $connections = [];
        foreach ($owned as [$product, $connection, $tables]) {
            $id = spl_object_id($connection);
            $connections[$id] ??= ['connection' => $connection, 'products' => []];
            $connections[$id]['products'][$product] = array_values(array_unique([...$connections[$id]['products'][$product] ?? [], ...$tables]));
        }

        $usage = [];
        foreach ($connections as ['connection' => $connection, 'products' => $tablesOf]) {
            try {
                $all = $this->usage->measure($connection, array_values(array_unique(array_merge(...array_values($tablesOf)))));
            } catch (\Throwable $exception) {
                $this->logger?->warning('The tables of {product} could not be measured: {message}', ['product' => implode(', ', array_keys($tablesOf)), 'message' => $exception->getMessage()]);
                continue;
            }
            foreach ($tablesOf as $product => $tables) {
                $measured = new StorageUsage(
                    array_values(array_filter($all->tables, static fn (TableUsage $table): bool => \in_array($table->name, $tables, true))),
                    array_values(array_intersect($tables, $all->missing)),
                );
                $usage[$product] = isset($usage[$product]) ? $usage[$product]->merge($measured) : $measured;
            }
        }

        return $usage;
    }

    /**
     * @param list<string> $products
     *
     * @return list<array{string, Connection, list<string>}>
     */
    private function guessed(array $products): array
    {
        if (null === $this->connection || [] === $products) {
            return [];
        }

        try {
            $tables = $this->connection->createSchemaManager()->listTableNames();
        } catch (\Throwable $exception) {
            $this->logger?->warning('The tables could not be listed for the general page: {message}', ['message' => $exception->getMessage()]);

            return [];
        }

        $owned = [];
        foreach ($products as $product) {
            $own = array_values(array_filter($tables, static fn (string $table): bool => str_starts_with(strtolower($table), $product.'_')));
            if ([] !== $own) {
                $owned[] = [$product, $this->connection, $own];
            }
        }

        return $owned;
    }
}
