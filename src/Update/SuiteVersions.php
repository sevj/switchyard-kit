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
     * @param list<string> $products the products' ids
     *
     * @return array{products: array<string, PackageVersion>, foundation: list<PackageVersion>}
     */
    public function all(array $products): array
    {
        $byProduct = [];
        foreach ($products as $id) {
            $package = $this->packages[$id] ?? 'sevj/'.$id;
            if (self::installed($package)) {
                $byProduct[$id] = $package;
            }
        }
        $foundation = array_values(array_filter(self::FOUNDATION, self::installed(...)));

        $latest = $this->releases->latest(array_values(array_unique([...array_values($byProduct), ...$foundation])));

        return [
            'products' => array_map(fn (string $package): PackageVersion => $this->version($package, $latest[$package] ?? null), $byProduct),
            'foundation' => array_map(fn (string $package): PackageVersion => $this->version($package, $latest[$package] ?? null), $foundation),
        ];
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

    private static function installed(string $package): bool
    {
        return class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($package);
    }
}
