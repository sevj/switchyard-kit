<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Switchyard\Kit\Doctrine\TableLookup;

/**
 * The suite's users in one table (`switchyard_user`), through Doctrine DBAL: no ORM needed.
 *
 * @internal products and hosts go through UserManager
 */
final readonly class UserStore
{
    /**
     * Once the table is there it stays for the life of the process: a page asks more than once (the shell, the
     * page), and each answer lists the database's tables.
     *
     * @var \ArrayObject<string, bool>
     */
    private \ArrayObject $found;

    public function __construct(
        private Connection $connection,
        private string $table = 'switchyard_user',
    ) {
        /** @var \ArrayObject<string, bool> $found */
        $found = new \ArrayObject();
        $this->found = $found;
    }

    /**
     * Whether the table has the timezone column (kit 1.10): until switchyard:setup adds it, a user is still written,
     * without their time zone. Asked on writes only, which are rare.
     */
    private function hasTimezone(): bool
    {
        return $this->found['timezone'] ??= \array_key_exists('timezone', array_change_key_case($this->connection->createSchemaManager()->listTableColumns($this->table)));
    }

    public function exists(): bool
    {
        if (!isset($this->found['table']) && TableLookup::exists($this->connection, $this->table)) {
            $this->found['table'] = true;
        }

        return isset($this->found['table']);
    }

    /**
     * @return list<string> the SQL that creates the table, for a migration
     */
    public function setupSql(): array
    {
        $schema = new Schema();
        self::define($schema, $this->table);

        return $schema->toSql($this->connection->getDatabasePlatform());
    }

    /**
     * Adds the user table to a schema, as `switchyard:setup` and setupSql() create it.
     */
    public static function define(Schema $schema, string $name): void
    {
        $table = $schema->createTable($name);
        $table->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $table->addColumn('email', Types::STRING, ['length' => 180]);
        $table->addColumn('password', Types::STRING, ['length' => 255]);
        $table->addColumn('display_name', Types::STRING, ['length' => 180, 'notnull' => false]);
        $table->addColumn('enabled', Types::BOOLEAN, ['default' => true]);
        $table->addColumn('suite_admin', Types::BOOLEAN, ['default' => false]);
        $table->addColumn('access', Types::JSON);
        $table->addColumn('roles', Types::JSON);
        $table->addColumn('locale', Types::STRING, ['length' => 8, 'notnull' => false]);
        $table->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $table->addColumn('last_login_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('timezone', Types::STRING, ['length' => 64, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['email'], 'uniq_'.$name.'_email');
    }

    /**
     * Creates the table when it is missing.
     *
     * @return list<string> the statements run, none when the table already exists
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

    public function find(int $id): ?User
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $this->table), [$id]);

        return false === $row ? null : self::hydrate($row);
    }

    public function findByEmail(string $email): ?User
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE LOWER(email) = ?', $this->table), [mb_strtolower($email)]);

        return false === $row ? null : self::hydrate($row);
    }

    /**
     * @return list<User>
     */
    public function search(string $query, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->searchClause($query);
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT * FROM %s%s ORDER BY email LIMIT %d OFFSET %d', $this->table, $where, $limit, $offset),
            $parameters,
        );

        return array_map(self::hydrate(...), $rows);
    }

    public function count(string $query = ''): int
    {
        [$where, $parameters] = $this->searchClause($query);

        return self::integer($this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s%s', $this->table, $where), $parameters));
    }

    public function countActiveSuiteAdmins(): int
    {
        return self::integer($this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE suite_admin = ? AND enabled = ?', $this->table), [true, true], [Types::BOOLEAN, Types::BOOLEAN]));
    }

    public function insert(User $user): User
    {
        $this->connection->insert($this->table, $this->columns($user), self::types());

        return $this->findByEmail($user->email) ?? throw new \LogicException('The user just inserted was not found.');
    }

    public function update(User $user): void
    {
        if (null === $user->id) {
            throw new \LogicException('Only a stored user can be updated.');
        }

        $this->connection->update($this->table, $this->columns($user), ['id' => $user->id], self::types());
    }

    public function delete(int $id): void
    {
        $this->connection->delete($this->table, ['id' => $id]);
    }

    public function touchLogin(int $id, \DateTimeImmutable $at): void
    {
        $this->connection->update($this->table, ['last_login_at' => $at], ['id' => $id], ['last_login_at' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function searchClause(string $query): array
    {
        $query = trim($query);

        if ('' === $query) {
            return ['', []];
        }

        $like = '%'.mb_strtolower($query).'%';

        return [" WHERE LOWER(email) LIKE ? OR LOWER(COALESCE(display_name, '')) LIKE ?", [$like, $like]];
    }

    /**
     * @return array<string, mixed>
     */
    private function columns(User $user): array
    {
        $columns = [
            'email' => $user->email,
            'password' => $user->password,
            'display_name' => $user->displayName,
            'enabled' => $user->enabled,
            'suite_admin' => $user->suiteAdmin,
            'access' => array_map(static fn (AccessLevel $level): string => $level->value, $user->access),
            'roles' => $user->extraRoles,
            'locale' => $user->locale,
            'created_at' => $user->createdAt,
            'last_login_at' => $user->lastLoginAt,
        ];
        if ($this->hasTimezone()) {
            $columns['timezone'] = $user->timezone;
        }

        return $columns;
    }

    /**
     * @return array<string, string>
     */
    private static function types(): array
    {
        return [
            'enabled' => Types::BOOLEAN,
            'suite_admin' => Types::BOOLEAN,
            'access' => Types::JSON,
            'roles' => Types::JSON,
            'created_at' => Types::DATETIME_IMMUTABLE,
            'last_login_at' => Types::DATETIME_IMMUTABLE,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): User
    {
        $access = [];

        foreach (self::decode($row['access'] ?? null) as $product => $level) {
            $value = \is_string($level) ? AccessLevel::tryFrom($level) : null;

            if (\is_string($product) && null !== $value) {
                $access[$product] = $value;
            }
        }

        $roles = array_values(array_filter(self::decode($row['roles'] ?? null), 'is_string'));

        return new User(
            id: (int) self::scalar($row['id']),
            email: (string) self::scalar($row['email']),
            password: (string) self::scalar($row['password']),
            displayName: null === $row['display_name'] ? null : (string) self::scalar($row['display_name']),
            enabled: (bool) $row['enabled'],
            suiteAdmin: (bool) $row['suite_admin'],
            access: $access,
            extraRoles: $roles,
            locale: null === $row['locale'] ? null : (string) self::scalar($row['locale']),
            createdAt: new \DateTimeImmutable((string) self::scalar($row['created_at'])),
            lastLoginAt: null === $row['last_login_at'] ? null : new \DateTimeImmutable((string) self::scalar($row['last_login_at'])),
            timezone: isset($row['timezone']) ? (string) self::scalar($row['timezone']) : null,
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(mixed $json): array
    {
        if (\is_array($json)) {
            return $json;
        }

        $decoded = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }

    private static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function scalar(mixed $value): string|int|float|bool
    {
        if (!\is_scalar($value)) {
            throw new \UnexpectedValueException('A user column holds an unexpected value.');
        }

        return $value;
    }
}
