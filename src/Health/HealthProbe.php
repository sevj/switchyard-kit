<?php

declare(strict_types=1);

namespace Switchyard\Kit\Health;

/**
 * An HTTP probe a product offers to an orchestrator or a load balancer: "GET /_tollbooth/health/ready, 503
 * only when a check is critical". The URL comes from the product's router; the meaning is already translated.
 */
final readonly class HealthProbe
{
    public function __construct(
        public string $method,
        public string $url,
        public string $meaning,
    ) {
    }
}
