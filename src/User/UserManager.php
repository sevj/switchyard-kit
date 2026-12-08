<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Creates and changes users, with the rules the screens and the commands share.
 */
final readonly class UserManager
{
    public const int MIN_PASSWORD_LENGTH = 8;
    public const array LOCALES = ['en', 'fr'];
    private const int PAGE = 500;

    public function __construct(
        private UserStore $store,
        private PasswordHasherFactoryInterface $hashers,
    ) {
    }

    /**
     * Creates the users table when it is missing.
     *
     * @return bool whether the table was created
     */
    public function setup(): bool
    {
        return [] !== $this->store->setup();
    }

    public function isSetUp(): bool
    {
        return $this->store->exists();
    }

    /**
     * Every user, enabled or not, by email; none while the table is missing. For a product that picks
     * users itself (Flagman's recipients by role): read `enabled`, `suiteAdmin`, `accessTo()` and `locale`.
     *
     * @return iterable<User>
     */
    public function all(): iterable
    {
        if (!$this->store->exists()) {
            return;
        }

        for ($offset = 0;; $offset += self::PAGE) {
            $users = $this->store->search('', self::PAGE, $offset);

            yield from $users;

            if (\count($users) < self::PAGE) {
                return;
            }
        }
    }

    public function find(int $id): ?User
    {
        return $this->store->find($id);
    }

    public function findByEmail(string $email): ?User
    {
        return $this->store->findByEmail(mb_strtolower(trim($email)));
    }

    /**
     * Brings over a user from another user base, with the password hash it already has: Symfony rehashes it
     * at the next login when the algorithm changed. Leaves an existing user with the same email as it is.
     *
     * @param array<string, AccessLevel> $access
     *
     * @return User|null the imported user, or null when the email is already taken
     *
     * @throws UserRuleException when the email is not valid
     */
    public function import(string $email, string $passwordHash, ?string $displayName = null, bool $suiteAdmin = false, array $access = [], bool $enabled = true, ?\DateTimeImmutable $createdAt = null): ?User
    {
        $email = mb_strtolower(trim($email));

        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new UserRuleException('user.error.email');
        }

        if (null !== $this->store->findByEmail($email)) {
            return null;
        }

        return $this->store->insert(new User(
            id: null,
            email: $email,
            password: $passwordHash,
            displayName: self::name($displayName),
            enabled: $enabled,
            suiteAdmin: $suiteAdmin,
            access: $access,
            createdAt: $createdAt ?? new \DateTimeImmutable(),
        ));
    }

    /**
     * @param array<string, AccessLevel> $access
     *
     * @throws UserRuleException
     */
    public function create(string $email, string $plainPassword, ?string $displayName = null, bool $suiteAdmin = false, array $access = [], bool $enabled = true): User
    {
        $email = mb_strtolower(trim($email));

        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new UserRuleException('user.error.email');
        }

        if (null !== $this->store->findByEmail($email)) {
            throw new UserRuleException('user.error.email_taken');
        }

        return $this->store->insert(new User(
            id: null,
            email: $email,
            password: $this->hash($plainPassword),
            displayName: self::name($displayName),
            enabled: $enabled,
            suiteAdmin: $suiteAdmin,
            access: $access,
        ));
    }

    /**
     * @param array<string, AccessLevel> $access
     *
     * @throws UserRuleException
     */
    public function update(User $user, ?string $displayName, bool $suiteAdmin, array $access, bool $enabled, ?string $plainPassword = null): User
    {
        if ($this->losesLastAdmin($user, $suiteAdmin && $enabled)) {
            throw new UserRuleException('user.error.last_admin');
        }

        $updated = new User(
            id: $user->id,
            email: $user->email,
            password: null === $plainPassword || '' === $plainPassword ? $user->password : $this->hash($plainPassword),
            displayName: self::name($displayName),
            enabled: $enabled,
            suiteAdmin: $suiteAdmin,
            access: $access,
            extraRoles: $user->extraRoles,
            locale: $user->locale,
            createdAt: $user->createdAt,
            lastLoginAt: $user->lastLoginAt,
            timezone: $user->timezone,
        );
        $this->store->update($updated);

        return $updated;
    }

    /**
     * @throws UserRuleException
     */
    public function delete(User $user): void
    {
        if (null === $user->id || $this->losesLastAdmin($user, false)) {
            throw new UserRuleException('user.error.last_admin');
        }

        $this->store->delete($user->id);
    }

    /**
     * What a user changes on their own account: name and language.
     *
     * @throws UserRuleException
     */
    public function updateProfile(User $user, ?string $displayName, ?string $locale): User
    {
        if (null !== $locale && !\in_array($locale, self::LOCALES, true)) {
            throw new UserRuleException('user.error.locale');
        }

        $updated = new User($user->id, $user->email, $user->password, self::name($displayName), $user->enabled, $user->suiteAdmin, $user->access, $user->extraRoles, $locale, $user->createdAt, $user->lastLoginAt, timezone: $user->timezone);
        $this->store->update($updated);

        return $updated;
    }

    /**
     * The time zone the user reads dates in, an IANA identifier ("Europe/Paris"); null for the application's.
     *
     * @throws UserRuleException
     */
    public function updateTimezone(User $user, ?string $timezone): User
    {
        if (null !== $timezone && !DisplayTimezone::valid($timezone)) {
            throw new UserRuleException('user.error.timezone');
        }

        $updated = new User($user->id, $user->email, $user->password, $user->displayName, $user->enabled, $user->suiteAdmin, $user->access, $user->extraRoles, $user->locale, $user->createdAt, $user->lastLoginAt, timezone: $timezone);
        $this->store->update($updated);

        return $updated;
    }

    /**
     * @throws UserRuleException
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (!$this->hashers->getPasswordHasher(User::class)->verify($user->password, $currentPassword)) {
            throw new UserRuleException('user.error.current_password');
        }

        $this->store->update(new User($user->id, $user->email, $this->hash($newPassword), $user->displayName, $user->enabled, $user->suiteAdmin, $user->access, $user->extraRoles, $user->locale, $user->createdAt, $user->lastLoginAt, timezone: $user->timezone));
    }

    /**
     * @throws UserRuleException
     */
    private function hash(string $plainPassword): string
    {
        if (mb_strlen($plainPassword) < self::MIN_PASSWORD_LENGTH || '' === trim($plainPassword)) {
            throw new UserRuleException('user.error.password');
        }

        return $this->hashers->getPasswordHasher(User::class)->hash($plainPassword);
    }

    /**
     * Whether the change leaves the suite without an active suite admin.
     */
    private function losesLastAdmin(User $user, bool $stillActiveAdmin): bool
    {
        return $user->suiteAdmin && $user->enabled && !$stillActiveAdmin && $this->store->countActiveSuiteAdmins() <= 1;
    }

    private static function name(?string $displayName): ?string
    {
        $displayName = trim((string) $displayName);

        return '' === $displayName ? null : $displayName;
    }
}
