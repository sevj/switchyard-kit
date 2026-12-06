<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Token;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Switchyard\Kit\Doctrine\TableLookup;

/**
 * The personal access tokens in one table (`switchyard_access_token`), through Doctrine DBAL, on the users'
 * connection.
 *
 * @internal products and hosts go through AccessTokens
 */
final readonly class AccessTokenStore
{
    public function __construct(
        private Connection $connection,
        private string $table = 'switchyard_access_token',
    ) {
    }

    public static function define(Schema $schema, string $name): void
    {
        $table = $schema->createTable($name);
        $table->addColumn('id', Types::STRING, ['length' => 16]);
        $table->addColumn('user_id', Types::INTEGER);
        $table->addColumn('name', Types::STRING, ['length' => 100]);
        $table->addColumn('hash', Types::STRING, ['length' => 64]);
        $table->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $table->addColumn('expires_at', Types::DATETIME_IMMUTABLE);
        $table->addColumn('last_used_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['user_id'], 'idx_'.$name.'_user');
    }

    public function exists(): bool
    {
        return TableLookup::exists($this->connection, $this->table);
    }

    /**
     * @return list<string> the statements run, none when the table already exists
     */
    public function setup(): array
    {
        if ($this->exists()) {
            return [];
        }
        $schema = new Schema();
        self::define($schema, $this->table);
        $sql = $schema->toSql($this->connection->getDatabasePlatform());
        foreach ($sql as $statement) {
            $this->connection->executeStatement($statement);
        }

        return $sql;
    }

    public function insert(AccessToken $token, string $hash): void
    {
        $this->connection->insert($this->table, [
            'id' => $token->id,
            'user_id' => $token->userId,
            'name' => $token->name,
            'hash' => $hash,
            'created_at' => $token->createdAt,
            'expires_at' => $token->expiresAt,
        ], ['created_at' => Types::DATETIME_IMMUTABLE, 'expires_at' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * @return array{AccessToken, string}|null the token and its hash
     */
    public function find(string $id): ?array
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $this->table), [$id]);

        return false === $row ? null : [self::token($row), self::string($row['hash'])];
    }

    /**
     * @return list<AccessToken> newest first
     */
    public function ofUser(int $userId): array
    {
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s WHERE user_id = ? ORDER BY created_at DESC', $this->table), [$userId]);

        return array_map(self::token(...), $rows);
    }

    public function touch(string $id, \DateTimeImmutable $at): void
    {
        $this->connection->update($this->table, ['last_used_at' => $at], ['id' => $id], ['last_used_at' => Types::DATETIME_IMMUTABLE]);
    }

    public function delete(string $id): void
    {
        $this->connection->delete($this->table, ['id' => $id]);
    }

    public function deleteOfUser(int $userId): void
    {
        $this->connection->delete($this->table, ['user_id' => $userId]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function token(array $row): AccessToken
    {
        return new AccessToken(
            self::string($row['id']),
            (int) self::string($row['user_id']),
            self::string($row['name']),
            self::date($row['created_at']) ?? new \DateTimeImmutable(),
            self::date($row['expires_at']) ?? new \DateTimeImmutable(),
            self::date($row['last_used_at'] ?? null),
        );
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) && '' !== $value ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }
}
