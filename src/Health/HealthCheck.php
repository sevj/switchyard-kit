<?php

declare(strict_types=1);

namespace Switchyard\Kit\Health;

/**
 * One finding of a product's health. The label and detail are final text, already translated by the
 * product in the request's language.
 */
final readonly class HealthCheck
{
    /**
     * @param string  $id  stable across requests and releases, such as "collector" or "workers": monitoring
     *                     tools read it from /switchyard/health.json
     * @param ?string $url the product screen that explains it
     */
    public function __construct(
        public string $id,
        public string $label,
        public HealthStatus $status,
        public ?string $detail = null,
        public ?string $url = null,
        /** How long the check took, when the product measures it. */
        public ?float $durationMs = null,
    ) {
    }
}
