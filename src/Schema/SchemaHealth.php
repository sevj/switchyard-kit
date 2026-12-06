<?php

declare(strict_types=1);

namespace Switchyard\Kit\Schema;

use Doctrine\DBAL\Connection;
use Switchyard\Kit\Health\HealthCheck;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Product\ProductInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The suite's check that no product's tables are behind its code, so a forgotten `switchyard:setup`
 * shows on the health page and reaches the alerting product. Reading the schema costs a few queries per
 * product: the answer is kept five minutes, and `switchyard:setup` forgets it.
 *
 * @internal
 */
final readonly class SchemaHealth implements HealthCheckProviderInterface
{
    private const string CACHE_KEY = 'switchyard_kit.schema_health';

    /**
     * @param iterable<SchemaProviderInterface> $providers
     * @param iterable<ProductInterface>        $products
     */
    public function __construct(
        private iterable $providers,
        private iterable $products,
        private ?CacheInterface $cache = null,
        private ?TranslatorInterface $translator = null,
        private int $ttl = 300,
    ) {
    }

    public function product(): string
    {
        return HealthReport::SUITE;
    }

    public function checks(): iterable
    {
        $behind = $this->behind();
        if (null === $behind) {
            return;
        }

        if ([] === $behind) {
            yield new HealthCheck('schema', $this->trans('schema.health.label', [], 'Database tables'), HealthStatus::Ok, $this->trans('schema.health.ok', [], 'Every product\'s tables match its version.'));

            return;
        }

        $names = [HealthReport::SUITE => 'Switchyard'];
        foreach ($this->products as $product) {
            $names[$product->id()] = $product->name();
        }
        $parts = [];
        foreach ($behind as $product => $count) {
            $parts[] = $this->trans('schema.health.product', ['%product%' => $names[$product] ?? $product, '%count%' => $count], '%product%: %count% pending');
        }

        yield new HealthCheck(
            'schema',
            $this->trans('schema.health.label', [], 'Database tables'),
            HealthStatus::Warning,
            implode(' · ', $parts).'. '.$this->trans('schema.health.run', [], 'Run bin/console switchyard:setup.'),
        );
    }

    public function forget(): void
    {
        $this->cache?->delete(self::CACHE_KEY);
    }

    /**
     * @return ?array<string, int> pending changes by product, null when no product declares tables
     */
    private function behind(): ?array
    {
        if (null === $this->cache) {
            return $this->measure();
        }

        /** @var ?array<string, int> */
        return $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): ?array {
            $item->expiresAfter($this->ttl);

            return $this->measure();
        });
    }

    /**
     * @return ?array<string, int>
     */
    private function measure(): ?array
    {
        $behind = [];
        $any = false;
        // One read of each database for every product, instead of each product reading it table by table: two
        // connections to the same database (the host's, one a product keeps for its own writes) share it.
        $live = [];
        foreach ($this->providers as $provider) {
            $any = true;
            if ($provider instanceof DbalSchemaProvider) {
                $connection = $provider->connection();
                $count = $provider->pendingCount($live[self::database($connection)] ??= new LiveSchema($connection));
            } else {
                $count = \count($provider->pendingSql());
            }
            if ($count > 0) {
                $behind[$provider->product()] = ($behind[$provider->product()] ?? 0) + $count;
            }
        }

        return $any ? $behind : null;
    }

    /**
     * Which database a connection reaches, from its parameters; an in-memory SQLite database is its connection's own.
     */
    private static function database(Connection $connection): string
    {
        $params = $connection->getParams();
        if (true === ($params['memory'] ?? false)) {
            return 'connection:'.spl_object_id($connection);
        }
        $reached = [];
        foreach (['driver', 'driverClass', 'host', 'port', 'unix_socket', 'dbname', 'path', 'user'] as $key) {
            $value = $params[$key] ?? null;
            $reached[$key] = \is_scalar($value) ? (string) $value : null;
        }

        return 'database:'.hash('xxh128', serialize($reached));
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function trans(string $key, array $parameters, string $fallback): string
    {
        return $this->translator?->trans($key, $parameters, 'switchyard') ?? strtr($fallback, $parameters);
    }
}
