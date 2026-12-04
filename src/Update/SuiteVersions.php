<?php

declare(strict_types=1);

namespace Switchyard\Kit\Update;

use Composer\InstalledVersions;

/**
 * The installed version of each product and of the suite's foundation (kit, ui, contracts), with the latest
 * each one published. A product's package is "sevj/<id>" unless switchyard.updates.packages says otherwise.
 *
 * @internal
 */
final readonly class SuiteVersions
{
    public const array FOUNDATION = ['sevj/switchyard-kit', 'sevj/switchyard-ui', 'sevj/switchyard-contracts'];

    /**
     * @param array<string, string> $packages product id => Composer package, for products not named sevj/<id>
     */
    public function __construct(
        private LatestReleases $releases,
        private array $packages = [],
    ) {
    }

    public function checking(): bool
    {
        return $this->releases->enabled();
    }

    /**
     * The products' packages, then the foundation's, without their latest versions: nothing is asked of GitHub.
     *
     * @param list<string> $products the products' ids
     *
     * @return list<PackageVersion>
     */
    public function installed(array $products): array
    {
        return array_map(fn (string $package): PackageVersion => $this->version($package, null), $this->packages($products));
    }

    /**
     * The same with the latest version each one published, read live: it waits for GitHub.
     *
     * @param list<string> $products the products' ids
     *
     * @return list<PackageVersion>
     */
    public function latest(array $products): array
    {
        $packages = $this->packages($products);
        $latest = $this->releases->latest($packages);

        return array_map(fn (string $package): PackageVersion => $this->version($package, $latest[$package] ?? null), $packages);
    }

    /**
     * @param list<string> $products
     *
     * @return list<string>
     */
    private function packages(array $products): array
    {
        $packages = array_map(fn (string $id): string => $this->packages[$id] ?? 'sevj/'.$id, $products);

        return array_values(array_unique(array_filter([...$packages, ...self::FOUNDATION], self::isInstalled(...))));
    }

    private function version(string $package, ?string $latest): PackageVersion
    {
        $reference = InstalledVersions::getReference($package);

        return new PackageVersion(
            $package,
            InstalledVersions::getPrettyVersion($package) ?? 'dev',
            null === $reference ? null : substr($reference, 0, 7),
            $latest,
            \sprintf('https://github.com/%s/blob/main/CHANGELOG.md', $package),
        );
    }

    private static function isInstalled(string $package): bool
    {
        return class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($package);
    }
}
