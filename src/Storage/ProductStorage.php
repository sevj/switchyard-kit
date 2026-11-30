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
        $usage = [];
        $declared = [];
        foreach ($this->schemas as $schema) {
            $product = $schema->product();
            if (!\in_array($product, $products, true)) {
                continue;
            }
            $declared[$product] = true;
            try {
                $measured = $this->usage->measure($schema->connection(), $schema->tables());
            } catch (\Throwable $exception) {
                $this->logger?->warning('The tables of {product} could not be measured: {message}', ['product' => $product, 'message' => $exception->getMessage()]);
                continue;
            }
            $usage[$product] = isset($usage[$product]) ? $usage[$product]->merge($measured) : $measured;
        }

        foreach ($this->guessed(array_values(array_filter($products, static fn (string $product): bool => !isset($declared[$product])))) as $product => $measured) {
            $usage[$product] = $measured;
        }

        return array_filter($usage, static fn (StorageUsage $measured): bool => $measured->count() > 0 || [] !== $measured->missing);
    }

    /**
     * @param list<string> $products
     *
     * @return array<string, StorageUsage>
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

        $usage = [];
        foreach ($products as $product) {
            $own = array_values(array_filter($tables, static fn (string $table): bool => str_starts_with(strtolower($table), $product.'_')));
            if ([] === $own) {
                continue;
            }
            try {
                $usage[$product] = $this->usage->measure($this->connection, $own);
            } catch (\Throwable $exception) {
                $this->logger?->warning('The tables of {product} could not be measured: {message}', ['product' => $product, 'message' => $exception->getMessage()]);
            }
        }

        return $usage;
    }
}
