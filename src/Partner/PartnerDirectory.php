<?php

declare(strict_types=1);

namespace Switchyard\Kit\Partner;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Partner\PartnerKey;
use Switchyard\Contracts\Partner\PartnerSection;
use Switchyard\Contracts\Partner\PartnerSectionProviderInterface;
use Switchyard\Contracts\Partner\PartnerTone;

/**
 * Every partner the suite knows: declared in `switchyard.partners`, created from the screens, or known by
 * a product (a Tollbooth source, a Signalbox partner), with each product's section.
 *
 * @internal
 *
 * @phpstan-import-type Contact from PartnerIdentity
 *
 * @phpstan-type PartnerConfig array{name: ?string, owner: ?string, notes: ?string, contacts: list<Contact>, links: array<string, string>}
 */
final class PartnerDirectory
{
    /**
     * @var array<string, array<string, mixed>>|null
     */
    private ?array $rows = null;

    /**
     * @param array<string, PartnerConfig> $configured
     * @param iterable<object>             $providers  PartnerSectionProviderInterface, when switchyard-contracts is installed
     */
    public function __construct(
        private readonly array $configured,
        private readonly iterable $providers = [],
        private readonly ?PartnerStore $store = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function editable(): bool
    {
        return null !== $this->store;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        $keys = [...array_keys($this->configured), ...array_keys($this->rows())];
        foreach ($this->providers() as $provider) {
            try {
                foreach ($provider->partnerKeys() as $key) {
                    $keys[] = $key;
                }
            } catch (\Throwable $exception) {
                $this->logger?->error('{product} could not list its partners: {message}', ['product' => $provider->product(), 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }
        $keys = array_values(array_unique(array_filter($keys, static fn (string $key): bool => self::valid($key))));
        sort($keys);

        return $keys;
    }

    public function has(string $key): bool
    {
        return \in_array($key, $this->keys(), true);
    }

    public function identity(string $key): PartnerIdentity
    {
        $config = $this->configured[$key] ?? null;
        $row = $this->rows()[$key] ?? null;
        $field = static fn (string $name): mixed => null !== $row && null !== ($row[$name] ?? null) ? $row[$name] : ($config[$name] ?? null);
        $edited = null === $row ? [] : array_values(array_filter(PartnerIdentity::FIELDS, static fn (string $name): bool => null !== ($row[$name] ?? null)));
        $configured = null === $config ? [] : array_values(array_filter(PartnerIdentity::FIELDS, static fn (string $name): bool => null !== $config[$name] && [] !== $config[$name]));

        $name = $field('name');
        $owner = $field('owner');
        $notes = $field('notes');
        $contacts = $field('contacts');
        $links = $field('links');
        $updatedBy = $row['updated_by'] ?? null;
        $updatedAt = $row['updated_at'] ?? null;

        return new PartnerIdentity(
            $key,
            \is_string($name) && '' !== $name ? $name : $key,
            \is_string($owner) && '' !== $owner ? $owner : null,
            \is_string($notes) && '' !== $notes ? $notes : null,
            \is_array($contacts) ? PartnerStore::contacts($contacts) : [],
            \is_array($links) ? PartnerStore::links($links) : [],
            $edited,
            $configured,
            \is_string($updatedBy) ? $updatedBy : null,
            $updatedAt instanceof \DateTimeImmutable ? $updatedAt : null,
        );
    }

    /**
     * @return array<string, PartnerSection> section per product
     */
    public function sections(string $key): array
    {
        $sections = [];
        foreach ($this->providers() as $provider) {
            try {
                $section = $provider->section($key);
            } catch (\Throwable $exception) {
                $this->logger?->error('{product} could not describe partner {key}: {message}', ['product' => $provider->product(), 'key' => $key, 'message' => $exception->getMessage(), 'exception' => $exception]);
                continue;
            }
            if (null !== $section) {
                $sections[$provider->product()] = $section;
            }
        }

        return $sections;
    }

    /**
     * @return list<string> the products that know the partner
     */
    public function productsOf(string $key): array
    {
        $products = [];
        foreach ($this->providers() as $provider) {
            try {
                if (\in_array($key, [...$provider->partnerKeys()], true)) {
                    $products[] = $provider->product();
                }
            } catch (\Throwable) {
            }
        }

        return $products;
    }

    /**
     * @param array<string, PartnerSection> $sections
     */
    public static function tone(array $sections): string
    {
        if (!class_exists(PartnerTone::class)) {
            return 'neutral';
        }

        return PartnerTone::worst(array_map(static fn (PartnerSection $section): PartnerTone => $section->tone, $sections))->value;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function save(string $key, array $fields, ?string $by): void
    {
        if (null === $this->store) {
            throw new \LogicException('Partners are edited in the database: turn switchyard.partner_storage on.');
        }
        $this->store->save($key, $fields, $by, new \DateTimeImmutable());
        $this->rows = null;
    }

    public static function valid(string $key): bool
    {
        return class_exists(PartnerKey::class) ? PartnerKey::isValid($key) : 1 === preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $key);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        if (null === $this->rows) {
            try {
                $this->rows = null === $this->store ? [] : $this->store->all();
            } catch (\Throwable $exception) {
                $this->logger?->error('The partner table cannot be read: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);
                $this->rows = [];
            }
        }

        return $this->rows;
    }

    /**
     * @return iterable<PartnerSectionProviderInterface>
     */
    private function providers(): iterable
    {
        if (!interface_exists(PartnerSectionProviderInterface::class)) {
            return;
        }
        foreach ($this->providers as $provider) {
            if ($provider instanceof PartnerSectionProviderInterface) {
                yield $provider;
            }
        }
    }
}
