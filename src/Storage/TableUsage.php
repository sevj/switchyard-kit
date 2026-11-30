<?php

declare(strict_types=1);

namespace Switchyard\Kit\Storage;

/**
 * One table of a product, as the database reports it. Rows are the database's estimate (exact on SQLite),
 * null when it has none yet; bytes count the table, its indexes and its large values, null when the database
 * cannot tell.
 */
final readonly class TableUsage
{
    public function __construct(
        public string $name,
        public ?int $rows,
        public ?int $bytes,
    ) {
    }
}
