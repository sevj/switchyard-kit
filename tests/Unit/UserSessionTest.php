<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\User;

final class UserSessionTest extends TestCase
{
    #[Test]
    public function anUpgradedPasswordHashKeepsTheSession(): void
    {
        $before = self::user(password_hash('secret-secret', \PASSWORD_BCRYPT, ['cost' => 4]));
        $after = self::user(password_hash('secret-secret', \PASSWORD_BCRYPT, ['cost' => 5]));

        self::assertTrue($before->isEqualTo($after));
    }

    #[Test]
    public function aNewPasswordEndsTheSession(): void
    {
        $before = self::user(password_hash('secret-secret', \PASSWORD_BCRYPT, ['cost' => 4]));
        $after = self::user(password_hash('another-secret', \PASSWORD_BCRYPT, ['cost' => 4]));

        self::assertFalse($before->isEqualTo($after));
    }

    #[Test]
    public function aChangedAccessOrADisabledUserEndsTheSession(): void
    {
        $hash = password_hash('secret-secret', \PASSWORD_BCRYPT, ['cost' => 4]);
        $user = self::user($hash);

        self::assertTrue($user->isEqualTo(self::user($hash)));
        self::assertFalse($user->isEqualTo(new User(1, 'ops@example.com', $hash, access: ['fluxx' => AccessLevel::Operator])));
        self::assertFalse($user->isEqualTo(new User(1, 'ops@example.com', $hash, enabled: false, access: ['fluxx' => AccessLevel::Viewer])));
        self::assertFalse($user->isEqualTo(new User(1, 'ops@example.com', $hash, suiteAdmin: true)));
    }

    private static function user(string $hash): User
    {
        return new User(1, 'ops@example.com', $hash, access: ['fluxx' => AccessLevel::Viewer]);
    }
}
