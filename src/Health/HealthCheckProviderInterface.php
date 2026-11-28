<?php

declare(strict_types=1);

namespace Switchyard\Kit\Health;

/**
 * A product's health, gathered by the suite's health page, its JSON endpoint, the suite bar's state
 * and the home page's "needs attention" (suite.md 3.4). Services implementing it are tagged
 * `switchyard.health` automatically.
 *
 * The kit asks only the providers of the products the current user can open, once per request (the
 * token-protected JSON endpoint reads every product). A provider that throws shows as one critical
 * check.
 */
interface HealthCheckProviderInterface
{
    /**
     * The product's id, as its ProductInterface::id().
     */
    public function product(): string;

    /**
     * @return iterable<HealthCheck>
     */
    public function checks(): iterable;
}
