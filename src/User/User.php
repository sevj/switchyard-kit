<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A user of the suite: one login for every product, an access level per product, or suite admin.
 */
final class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const string SUITE_ADMIN = 'ROLE_SWITCHYARD_ADMIN';

    /**
     * @param array<string, AccessLevel> $access     access level per product id
     * @param list<string>               $extraRoles roles set by the host, kept as they are
     * @param list<string>               $products   the installed products, which a suite admin may all operate
     *
     * @internal users are created through UserManager; read them through the properties and accessTo()
     */
    public function __construct(
        public readonly ?int $id,
        public readonly string $email,
        public readonly string $password,
        public readonly ?string $displayName = null,
        public readonly bool $enabled = true,
        public readonly bool $suiteAdmin = false,
        public readonly array $access = [],
        public readonly array $extraRoles = [],
        public readonly ?string $locale = null,
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
        public readonly ?\DateTimeImmutable $lastLoginAt = null,
        private readonly array $products = [],
        public readonly ?string $timezone = null,
    ) {
    }

    public function getUserIdentifier(): string
    {
        if ('' === $this->email) {
            throw new \LogicException('A user needs an email.');
        }

        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    /**
     * Derived from the suite admin switch and the access levels: nothing to keep in sync.
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = ['ROLE_USER'];

        if ($this->suiteAdmin) {
            $roles[] = self::SUITE_ADMIN;

            foreach ($this->products as $product) {
                $roles = [...$roles, ...AccessLevel::Operator->roles($product)];
            }
        } else {
            foreach ($this->access as $product => $level) {
                $roles = [...$roles, ...$level->roles($product)];
            }
        }

        return array_values(array_unique([...$roles, ...$this->extraRoles]));
    }

    public function accessTo(string $product): ?AccessLevel
    {
        return $this->suiteAdmin ? AccessLevel::Operator : ($this->access[$product] ?? null);
    }

    public function eraseCredentials(): void
    {
    }

    /**
     * Whether the session's user is still this one. A user is immutable, so when Symfony upgrades a
     * password hash at login (a higher cost, another algorithm) the session keeps the old hash: that
     * upgrade must not end the session, while a new password (same algorithm and cost) still does.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self
            || $user->email !== $this->email
            || $user->enabled !== $this->enabled
            || $user->suiteAdmin !== $this->suiteAdmin
            || $user->access != $this->access
            || $user->extraRoles !== $this->extraRoles
        ) {
            return false;
        }

        return $user->password === $this->password || self::isRehash($this->password, $user->password);
    }

    private static function isRehash(string $before, string $after): bool
    {
        $old = password_get_info($before);
        $new = password_get_info($after);

        return null !== $old['algo'] && null !== $new['algo'] && ($old['algo'] !== $new['algo'] || $old['options'] != $new['options']);
    }

    /**
     * @param list<string> $products
     */
    public function withProducts(array $products): self
    {
        return new self($this->id, $this->email, $this->password, $this->displayName, $this->enabled, $this->suiteAdmin, $this->access, $this->extraRoles, $this->locale, $this->createdAt, $this->lastLoginAt, $products, $this->timezone);
    }
}
