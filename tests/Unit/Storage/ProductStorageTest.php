<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Schema\SchemaProviderInterface;
use Switchyard\Kit\Storage\ProductStorage;
use Switchyard\Kit\Storage\TableUsage;

final class ProductStorageTest extends TestCase
{
    public function testEachProductGetsItsOwnTablesAndItsMissingOnes(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        foreach (['alpha_run', 'alpha_step', 'beta_call', 'gamma_item', 'host_order'] as $table) {
            $connection->executeStatement('CREATE TABLE '.$table.' (id INTEGER PRIMARY KEY)');
        }
        $alpha = $this->schema('alpha', $connection, ['alpha_run', 'alpha_step', 'alpha_lock']);
        $beta = $this->schema('beta', $connection, ['beta_call']);
        $absent = $this->schema('absent', $connection, ['host_order']);

        $usage = (new ProductStorage($connection, [$alpha, $beta, $absent]))->all(['alpha', 'beta', 'gamma', 'delta']);

        self::assertSame(['alpha', 'beta', 'gamma'], array_keys($usage));
        self::assertEqualsCanonicalizing(['alpha_run', 'alpha_step'], array_map(static fn (TableUsage $table): string => $table->name, $usage['alpha']->tables));
        self::assertSame(['alpha_lock'], $usage['alpha']->missing);
        self::assertSame([1, []], [$usage['beta']->count(), $usage['beta']->missing]);
        self::assertSame('gamma_item', $usage['gamma']->tables[0]->name, 'without a schema, the tables named after the product');
    }

    /**
     * @param list<string> $tables
     */
    private function schema(string $product, Connection $connection, array $tables): SchemaProviderInterface
    {
        $schema = self::createStub(SchemaProviderInterface::class);
        $schema->method('product')->willReturn($product);
        $schema->method('connection')->willReturn($connection);
        $schema->method('tables')->willReturn($tables);

        return $schema;
    }
}
