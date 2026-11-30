<?php

declare(strict_types=1);

namespace Switchyard\Kit\Schema;

use Doctrine\DBAL\Connection;

/**
 * The tables of one product, so that `switchyard:setup` creates and updates every installed product's
 * tables at once (storage-plan-2026-11-30.md, section 3). Services implementing it are tagged
 * `switchyard.schema` automatically.
 *
 * Most products extend DbalSchemaProvider, which only asks for the tables' definition and the upgrade
 * steps.
 */
interface SchemaProviderInterface
{
    /**
     * The product's id, as its ProductInterface::id(), or HealthReport::SUITE for the kit's own tables.
     */
    public function product(): string;

    /**
     * The connection the tables live on.
     */
    public function connection(): Connection;

    /**
     * @return list<string> the names of the tables the product owns
     */
    public function tables(): array;

    /**
     * @return list<string> the SQL that brings the tables to the current version, in order; empty when they
     *                      are up to date
     */
    public function pendingSql(): array;

    /**
     * Brings the tables to the current version.
     *
     * @return list<string> the statements run
     */
    public function apply(): array;
}
