<?php

declare(strict_types=1);

namespace Switchyard\Kit\Storage;

/**
 * What a product takes in its database: its tables, largest first, and those it declares but the database
 * does not have (a setup not run yet).
 */
final readonly class StorageUsage
{
    /**
     * @param list<TableUsage> $tables
     * @param list<string>     $missing
     */
    public function __construct(
        public array $tables,
        public array $missing = [],
    ) {
    }

    /**
     * The tables of both, largest first: a product whose tables live on two connections.
     */
    public function merge(self $other): self
    {
        $tables = [...$this->tables, ...$other->tables];
        usort($tables, static fn (TableUsage $a, TableUsage $b): int => [$b->bytes ?? -1, $b->rows ?? -1, $a->name] <=> [$a->bytes ?? -1, $a->rows ?? -1, $b->name]);

        return new self($tables, array_values(array_unique([...$this->missing, ...$other->missing])));
    }

    public function count(): int
    {
        return \count($this->tables);
    }

    /**
     * Null when the database gave the size of none of the tables.
     */
    public function bytes(): ?int
    {
        $sizes = array_filter(array_map(static fn (TableUsage $table): ?int => $table->bytes, $this->tables), static fn (?int $bytes): bool => null !== $bytes);

        return [] === $sizes ? null : array_sum($sizes);
    }

    /**
     * Null when the database has no estimate for any of the tables.
     */
    public function rows(): ?int
    {
        $rows = array_filter(array_map(static fn (TableUsage $table): ?int => $table->rows, $this->tables), static fn (?int $rows): bool => null !== $rows);

        return [] === $rows ? null : array_sum($rows);
    }

    /**
     * @return list<TableUsage>
     */
    public function largest(int $limit): array
    {
        return \array_slice($this->tables, 0, $limit);
    }
}
