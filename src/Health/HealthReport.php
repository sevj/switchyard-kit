<?php

declare(strict_types=1);

namespace Switchyard\Kit\Health;

use Switchyard\Kit\Suite\SuiteProducts;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Every product's health checks, gathered once per request: the suite's health page and JSON endpoint,
 * the overview's "needs attention" and the products' cards read it.
 *
 * @internal
 */
final class HealthReport implements ResetInterface
{
    /** The id under which the kit reports its own checks, listed before the products. */
    public const string SUITE = 'switchyard';

    /** @var array<string, array<string, list<HealthCheck>>> by scope ("all" or "openable"), then product */
    private array $checks = [];

    /**
     * @param iterable<HealthCheckProviderInterface> $providers
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly SuiteProducts $products,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    /**
     * @param bool $all every product's checks, not only those the current user can open (for the
     *                  token-protected JSON endpoint)
     *
     * @return array<string, list<HealthCheck>> by product id, in the products' order, worst check first;
     *                                          products without a provider are left out
     */
    public function byProduct(bool $all = false): array
    {
        $scope = $all ? 'all' : 'openable';

        if (isset($this->checks[$scope])) {
            return $this->checks[$scope];
        }

        $installed = $this->products->all();
        $gathered = [];

        foreach ($this->providers as $provider) {
            $product = $provider->product();

            // "switchyard" is the suite itself (the kit's own checks, such as the links): always there.
            if (self::SUITE !== $product && (!isset($installed[$product]) || (!$all && !$this->products->canOpen($product)))) {
                continue;
            }

            try {
                foreach ($provider->checks() as $check) {
                    $gathered[$product][] = $check;
                }
            } catch (\Throwable $exception) {
                $gathered[$product][] = new HealthCheck(
                    'provider',
                    $this->translator?->trans('health.provider_failed', [], 'switchyard') ?? 'Health provider failed',
                    HealthStatus::Critical,
                    $exception::class.': '.$exception->getMessage(),
                );
            }
        }

        $ordered = [];

        foreach ([self::SUITE, ...array_keys($installed)] as $product) {
            if (isset($gathered[$product])) {
                $ordered[$product] = self::worstFirst($gathered[$product]);
            }
        }

        return $this->checks[$scope] = $ordered;
    }

    /**
     * The worst status of a product, or of the whole suite when $product is null.
     */
    public function status(?string $product = null, bool $all = false): HealthStatus
    {
        $checks = $this->byProduct($all);
        $checks = null === $product ? array_merge(...array_values($checks)) : ($checks[$product] ?? []);

        return HealthStatus::worst(array_map(static fn (HealthCheck $check): HealthStatus => $check->status, $checks));
    }

    /**
     * The warning and critical checks, worst first, then in the products' order: the overview's
     * "needs attention" (suite.md 2.8).
     *
     * @return list<array{product: string, check: HealthCheck}>
     */
    public function attention(): array
    {
        $items = [];

        foreach ($this->byProduct() as $product => $checks) {
            foreach ($checks as $check) {
                if ($check->status->severity() >= HealthStatus::Warning->severity()) {
                    $items[] = ['product' => $product, 'check' => $check];
                }
            }
        }

        // usort is stable: the products' order stays within one status.
        usort($items, static fn (array $a, array $b): int => $b['check']->status->severity() <=> $a['check']->status->severity());

        return $items;
    }

    public function reset(): void
    {
        $this->checks = [];
    }

    /**
     * @param list<HealthCheck> $checks
     *
     * @return list<HealthCheck>
     */
    private static function worstFirst(array $checks): array
    {
        usort($checks, static fn (HealthCheck $a, HealthCheck $b): int => $b->status->severity() <=> $a->status->severity());

        return $checks;
    }
}
