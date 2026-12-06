<?php

declare(strict_types=1);

namespace Switchyard\Kit\Schema;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;

/**
 * One read of a connection's tables and of the upgrade steps recorded on it, shared by every product's
 * check: SchemaHealth compares each product with it instead of letting each read the database table by
 * table.
 *
 * @internal
 */
final class LiveSchema
{
    private ?Schema $schema = null;

    /** @var ?array<string, list<string>> */
    private ?array $steps = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The tables as they are, without the application's schema assets filter (see DbalSchemaProvider).
     */
    public function schema(): Schema
    {
        if (null === $this->schema) {
            $configuration = $this->connection->getConfiguration();
            $filter = $configuration->getSchemaAssetsFilter();
            $configuration->setSchemaAssetsFilter(static fn (): bool => true);

            try {
                $this->schema = $this->connection->createSchemaManager()->introspectSchema();
            } finally {
                $configuration->setSchemaAssetsFilter($filter);
            }
        }

        return $this->schema;
    }

    /**
     * @return list<string> the steps recorded for the product
     */
    public function steps(string $product): array
    {
        if (null === $this->steps) {
            $this->steps = [];
            if ($this->schema()->hasTable(DbalSchemaProvider::VERSION_TABLE)) {
                foreach ($this->connection->fetchAllNumeric(\sprintf('SELECT product, step FROM %s', DbalSchemaProvider::VERSION_TABLE)) as [$owner, $step]) {
                    if (\is_scalar($owner) && \is_scalar($step)) {
                        $this->steps[(string) $owner][] = (string) $step;
                    }
                }
            }
        }

        return $this->steps[$product] ?? [];
    }
}
