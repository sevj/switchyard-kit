<?php

declare(strict_types=1);

namespace Switchyard\Kit\Suite;

use Psr\Log\LoggerInterface;
use Switchyard\Kit\Health\HealthCheck;
use Switchyard\Kit\Health\HealthFact;
use Switchyard\Kit\Health\HealthProbe;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Health\ProductHealthDetailsProviderInterface;
use Switchyard\Kit\Link\LinkRegistry;
use Switchyard\Kit\Storage\ProductStorage;
use Switchyard\Kit\Storage\StorageUsage;
use Switchyard\Kit\Update\PackageVersion;
use Switchyard\Kit\Update\SuiteVersions;

/**
 * The suite's general page (/switchyard): a sentence on how the suite is doing, what needs someone, and one
 * block per product with its checks, its facts and its probes, the content of the products' former health
 * pages.
 *
 * @phpstan-type Block array{id: string, name: string, version: ?string, href: ?string, status: HealthStatus, problems: list<HealthCheck>, ok: list<HealthCheck>, checks: int, headline: list<string>, facts: list<HealthFact>, probes: list<HealthProbe>, open: bool, storage: ?StorageUsage}
 *
 * @internal
 */
final readonly class GeneralPage
{
    /** "Needs attention" shows this many lines, then "+ N more". */
    public const int ATTENTION = 3;

    /**
     * @param iterable<ProductHealthDetailsProviderInterface> $details
     */
    public function __construct(
        private SuiteProducts $products,
        private HealthReport $health,
        private iterable $details = [],
        private ?LinkRegistry $links = null,
        private ?LoggerInterface $logger = null,
        private ?ProductStorage $storage = null,
        private ?SuiteVersions $versions = null,
        private ?HostFacts $host = null,
    ) {
    }

    /**
     * @return array{status: HealthStatus, attention: list<array{product: string, check: HealthCheck}>, more: list<array{product: string, check: HealthCheck}>, blocks: list<Block>, checks: int, blocked: int, reporting: bool, suite: array{block: ?Block, application: ?array{php: string, opcache: bool, symfony: string, environment: string, debug: bool, disk_free: ?int, disk_total: ?int, cache: array{bytes: int, partial: bool}, logs: array{bytes: int, partial: bool}}, database: ?array{platform: string, version: ?string, name: ?string, bytes: ?int}, packages: list<PackageVersion>, checking: bool}}
     */
    public function build(): array
    {
        $byProduct = $this->health->byProduct();
        $attention = $this->health->attention();
        $details = $this->details();
        $products = $this->products->all();
        $ids = array_map(strval(...), array_keys($byProduct));
        $storage = $this->storage?->all($ids) ?? [];

        $blocks = [];
        foreach ($byProduct as $id => $checks) {
            $product = $products[$id] ?? null;
            $problems = array_values(array_filter($checks, static fn (HealthCheck $check): bool => $check->status->severity() >= HealthStatus::Warning->severity()));
            $ok = array_values(array_filter($checks, static fn (HealthCheck $check): bool => $check->status->severity() < HealthStatus::Warning->severity()));
            $detail = $details[$id] ?? ['headline' => [], 'facts' => [], 'probes' => []];
            $blocks[] = [
                'id' => $id,
                'name' => $product?->name() ?? (HealthReport::SUITE === $id ? 'Switchyard' : $id),
                'version' => $product?->version(),
                'href' => null !== $product && $this->products->canOpen($id) ? $this->products->home($product) : null,
                'status' => HealthStatus::worst(array_map(static fn (HealthCheck $check): HealthStatus => $check->status, $checks)),
                'problems' => $problems,
                'ok' => $ok,
                'checks' => \count($checks),
                'headline' => \array_slice($detail['headline'], 0, 2),
                'facts' => $detail['facts'],
                'probes' => $detail['probes'],
                'open' => [] !== $problems,
                'storage' => $storage[$id] ?? null,
            ];
        }

        // The suite's own checks open the page, with what the products share: the application, the database, the packages.
        $suite = null;
        foreach ($blocks as $index => $block) {
            if (HealthReport::SUITE === $block['id']) {
                $suite = $block;
                unset($blocks[$index]);
            }
        }
        $blocks = array_values($blocks);

        return [
            'status' => $this->health->status(),
            'attention' => \array_slice($attention, 0, self::ATTENTION),
            'more' => \array_slice($attention, self::ATTENTION),
            'blocks' => $blocks,
            'checks' => array_sum(array_map(static fn (array $block): int => $block['checks'], $blocks)),
            'blocked' => $this->blocked(),
            'reporting' => [] !== $byProduct,
            'suite' => [
                'block' => $suite,
                'application' => $this->host?->application(),
                'database' => $this->host?->database(),
                'packages' => $this->packages(),
                'checking' => $this->versions?->checking() ?? false,
            ],
        ];
    }

    /**
     * The packages with the latest version each one published, for the request the page sends once it is shown.
     *
     * @return array{packages: list<PackageVersion>, checking: bool}
     */
    public function latestPackages(): array
    {
        return [
            'packages' => $this->versions?->latest(array_keys($this->products->all())) ?? [],
            'checking' => $this->versions?->checking() ?? false,
        ];
    }

    /**
     * @return list<PackageVersion>
     */
    private function packages(): array
    {
        try {
            return $this->versions?->installed(array_keys($this->products->all())) ?? [];
        } catch (\Throwable $exception) {
            $this->logger?->warning('The suite\'s versions could not be read: {message}', ['message' => $exception->getMessage()]);

            return [];
        }
    }

    /**
     * @return array<string, array{headline: list<string>, facts: list<HealthFact>, probes: list<HealthProbe>}>
     */
    private function details(): array
    {
        $details = [];
        foreach ($this->details as $provider) {
            try {
                $details[$provider->product()] = ['headline' => $provider->headline(), 'facts' => $provider->facts(), 'probes' => $provider->probes()];
            } catch (\Throwable $exception) {
                $this->logger?->error('{product} could not give its health details: {message}', ['product' => $provider->product(), 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        return $details;
    }

    /**
     * The links with a problem on the yard plan, in the last hour.
     */
    private function blocked(): int
    {
        if (null === $this->links) {
            return 0;
        }
        try {
            return \count(array_filter($this->links->tracked(new \DateTimeImmutable('-1 hour')), static fn ($tracked): bool => $tracked->state->problem()));
        } catch (\Throwable $exception) {
            $this->logger?->warning('The yard plan could not be read for the general page: {message}', ['message' => $exception->getMessage()]);

            return 0;
        }
    }
}
