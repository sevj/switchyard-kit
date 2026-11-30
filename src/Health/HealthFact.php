<?php

declare(strict_types=1);

namespace Switchyard\Kit\Health;

/**
 * A fact about a product in its health block: its version, its storage, its configuration. Label and value
 * are final text, already translated.
 */
final readonly class HealthFact
{
    public function __construct(
        public string $label,
        public string $value,
    ) {
    }
}
