<?php

declare(strict_types=1);

namespace Switchyard\Kit\Schema;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Mcp\Token\AccessTokenStore;
use Switchyard\Kit\Partner\PartnerStore;
use Switchyard\Kit\User\UserStore;

/**
 * One of the kit's own tables (the suite's users, the edited partners), each on the connection the host
 * chose for it.
 *
 * @internal
 */
final class KitSchema extends DbalSchemaProvider
{
    public const string USERS = 'users';
    public const string PARTNERS = 'partners';
    public const string TOKENS = 'tokens';

    /**
     * @param self::USERS|self::PARTNERS|self::TOKENS $kind
     */
    public function __construct(
        Connection $connection,
        private readonly string $kind,
        private readonly string $table,
    ) {
        parent::__construct($connection);
    }

    public function product(): string
    {
        return HealthReport::SUITE;
    }

    protected function define(Schema $schema): void
    {
        match ($this->kind) {
            self::USERS => UserStore::define($schema, $this->table),
            self::PARTNERS => PartnerStore::define($schema, $this->table),
            self::TOKENS => AccessTokenStore::define($schema, $this->table),
        };
    }
}
