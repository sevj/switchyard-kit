<?php

declare(strict_types=1);

namespace Switchyard\Kit\Update;

/**
 * A package of the suite as installed, and the latest version it has published.
 */
final readonly class PackageVersion
{
    /**
     * @param string  $installed the version Composer installed: "2.7.0", or a branch ("dev-feature/x")
     * @param ?string $reference the commit installed, short
     * @param ?string $latest    the latest published version, null when unknown (no check, or it failed)
     * @param string  $releases  where its changes are listed, version by version
     */
    public function __construct(
        public string $package,
        public string $installed,
        public ?string $reference,
        public ?string $latest,
        public string $releases,
    ) {
    }

    /**
     * Whether a published version is installed, rather than a branch.
     */
    public function isRelease(): bool
    {
        return null !== self::normalize($this->installed);
    }

    public function updateAvailable(): bool
    {
        $installed = self::normalize($this->installed);

        return null !== $installed && null !== $this->latest && version_compare($this->latest, $installed, '>');
    }

    /**
     * The branch installed, without Composer's "dev-" prefix, or null for a published version.
     */
    public function branch(): ?string
    {
        if ($this->isRelease()) {
            return null;
        }

        return str_starts_with($this->installed, 'dev-') ? substr($this->installed, 4) : $this->installed;
    }

    /**
     * "2.7.0" from "v2.7.0" or "2.7.0"; null for anything else (a branch, a pre-release).
     */
    public static function normalize(string $version): ?string
    {
        return 1 === preg_match('/^v?(\d+\.\d+\.\d+)$/', $version, $match) ? $match[1] : null;
    }
}
