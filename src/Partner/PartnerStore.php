<?php

declare(strict_types=1);

namespace Switchyard\Kit\Partner;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Switchyard\Kit\Doctrine\TableLookup;

/**
 * What was edited about partners from the screens (`switchyard_partner`): one row per partner, a null
 * column for a field that keeps its configured value.
 *
 * @internal
 *
 * @phpstan-type Row array{name: ?string, owner: ?string, notes: ?string, contacts: ?list<array{name: string, email: string, phone: string, role: string}>, links: ?array<string, string>, updated_by: ?string, updated_at: ?\DateTimeImmutable}
 */
final readonly class PartnerStore
{
    /**
     * Once the table is there it stays for the life of the process: a page asks more than once (the shell, the
     * page), and each answer lists the database's tables.
     *
     * @var \ArrayObject<string, true>
     */
    private \ArrayObject $found;

    public function __construct(
        private Connection $connection,
        private string $table = 'switchyard_partner',
    ) {
        /** @var \ArrayObject<string, true> $found */
        $found = new \ArrayObject();
        $this->found = $found;
    }

    public function exists(): bool
    {
        if (!isset($this->found['table']) && TableLookup::exists($this->connection, $this->table)) {
            $this->found['table'] = true;
        }

        return isset($this->found['table']);
    }

    /**
     * @return list<string>
     */
    public function setupSql(): array
    {
        $schema = new Schema();
        self::define($schema, $this->table);

        return $schema->toSql($this->connection->getDatabasePlatform());
    }

    /**
     * Adds the partner table to a schema, as `switchyard:setup` and setupSql() create it.
     */
    public static function define(Schema $schema, string $name): void
    {
        $table = $schema->createTable($name);
        $table->addColumn('partner_key', Types::STRING, ['length' => 64]);
        $table->addColumn('name', Types::STRING, ['length' => 190, 'notnull' => false]);
        $table->addColumn('owner', Types::STRING, ['length' => 190, 'notnull' => false]);
        $table->addColumn('notes', Types::TEXT, ['notnull' => false]);
        $table->addColumn('contacts', Types::JSON, ['notnull' => false]);
        $table->addColumn('links', Types::JSON, ['notnull' => false]);
        $table->addColumn('updated_by', Types::STRING, ['length' => 190, 'notnull' => false]);
        $table->addColumn('updated_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $table->setPrimaryKey(['partner_key']);
    }

    /**
     * @return list<string>
     */
    public function setup(): array
    {
        if ($this->exists()) {
            return [];
        }
        $sql = $this->setupSql();
        foreach ($sql as $statement) {
            $this->connection->executeStatement($statement);
        }

        return $sql;
    }

    /**
     * @return array<string, Row>
     */
    public function all(): array
    {
        $rows = [];
        foreach ($this->connection->createQueryBuilder()->select('*')->from($this->table)->executeQuery()->fetchAllAssociative() as $row) {
            $rows[self::str($row['partner_key'])] = self::row($row);
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $fields the edited fields only; null puts a field back to its configured value
     */
    public function save(string $key, array $fields, ?string $by, \DateTimeImmutable $at): void
    {
        $values = ['updated_by' => $by, 'updated_at' => $at->format('Y-m-d H:i:s')];
        foreach ($fields as $field => $value) {
            $values[$field] = \in_array($field, ['contacts', 'links'], true) && null !== $value ? json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) : $value;
        }

        $exists = false !== $this->connection->createQueryBuilder()->select('1')->from($this->table)
            ->where('partner_key = :key')->setParameter('key', $key)->executeQuery()->fetchOne();
        if ($exists) {
            $this->connection->update($this->table, $values, ['partner_key' => $key]);

            return;
        }
        $this->connection->insert($this->table, ['partner_key' => $key] + $values);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return Row
     */
    private static function row(array $row): array
    {
        $contacts = null === $row['contacts'] ? null : json_decode(self::str($row['contacts']), true);
        $links = null === $row['links'] ? null : json_decode(self::str($row['links']), true);

        return [
            'name' => self::nullable($row['name']),
            'owner' => self::nullable($row['owner']),
            'notes' => self::nullable($row['notes']),
            'contacts' => \is_array($contacts) ? self::contacts($contacts) : null,
            'links' => \is_array($links) ? self::links($links) : null,
            'updated_by' => self::nullable($row['updated_by']),
            'updated_at' => null === $row['updated_at'] ? null : new \DateTimeImmutable(self::str($row['updated_at'])),
        ];
    }

    /**
     * @param array<mixed> $contacts
     *
     * @return list<array{name: string, email: string, phone: string, role: string}>
     */
    public static function contacts(array $contacts): array
    {
        $clean = [];
        foreach ($contacts as $contact) {
            if (!\is_array($contact)) {
                continue;
            }
            $entry = [
                'name' => trim(self::str($contact['name'] ?? '')),
                'email' => trim(self::str($contact['email'] ?? '')),
                'phone' => trim(self::str($contact['phone'] ?? '')),
                'role' => trim(self::str($contact['role'] ?? '')),
            ];
            if ('' !== $entry['name'].$entry['email'].$entry['phone']) {
                $clean[] = $entry;
            }
        }

        return $clean;
    }

    /**
     * @param array<mixed> $links
     *
     * @return array<string, string>
     */
    public static function links(array $links): array
    {
        $clean = [];
        foreach ($links as $label => $url) {
            $url = trim(self::str($url));
            if ('' !== $url && 1 === preg_match('#^https?://#i', $url)) {
                $clean[trim((string) $label)] = $url;
            }
        }

        return $clean;
    }

    private static function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function nullable(mixed $value): ?string
    {
        return null === $value ? null : self::str($value);
    }
}
