<?php

declare(strict_types=1);

namespace Switchyard\Kit\Partner;

/**
 * Who a partner is: from the configuration, with what was edited from the screens on top, field by field.
 *
 * @phpstan-type Contact array{name: string, email: string, phone: string, role: string}
 */
final readonly class PartnerIdentity
{
    public const array FIELDS = ['name', 'owner', 'notes', 'contacts', 'links'];

    /**
     * @param list<Contact>         $contacts
     * @param array<string, string> $links      label => URL: status page, documentation, ticket queue
     * @param list<string>          $edited     the fields edited from the screens, which win over the configuration
     * @param list<string>          $configured the fields the configuration sets
     */
    public function __construct(
        public string $key,
        public string $name,
        public ?string $owner = null,
        public ?string $notes = null,
        public array $contacts = [],
        public array $links = [],
        public array $edited = [],
        public array $configured = [],
        public ?string $updatedBy = null,
        public ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public function isEdited(string $field): bool
    {
        return \in_array($field, $this->edited, true);
    }

    public function differsFromConfiguration(string $field): bool
    {
        return $this->isEdited($field) && \in_array($field, $this->configured, true);
    }
}
