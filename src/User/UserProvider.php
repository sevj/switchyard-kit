<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

use Switchyard\Kit\Product\ProductInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The `switchyard_users` provider. A disabled user is not found, so they can't log in, and a
 * session of a user disabled meanwhile ends at the next request.
 *
 * Reached through its service id, switchyard_kit.user_provider.
 *
 * @internal
 *
 * @implements UserProviderInterface<User>
 */
final readonly class UserProvider implements UserProviderInterface, PasswordUpgraderInterface
{
    /**
     * @param iterable<ProductInterface> $products
     */
    public function __construct(
        private UserStore $store,
        private iterable $products,
    ) {
    }

    public function loadUserByIdentifier(string $identifier): User
    {
        $user = $this->store->findByEmail($identifier);

        if (null === $user || !$user->enabled) {
            $exception = new UserNotFoundException(\sprintf('No active user "%s".', $identifier));
            $exception->setUserIdentifier($identifier);

            throw $exception;
        }

        return $user->withProducts($this->productIds());
    }

    public function refreshUser(UserInterface $user): User
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Instances of "%s" are not supported.', $user::class));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class || is_subclass_of($class, User::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if ($user instanceof User && null !== $user->id) {
            $stored = $this->store->find($user->id);

            if (null !== $stored) {
                $this->store->update(new User($stored->id, $stored->email, $newHashedPassword, $stored->displayName, $stored->enabled, $stored->suiteAdmin, $stored->access, $stored->extraRoles, $stored->locale, $stored->createdAt, $stored->lastLoginAt, timezone: $stored->timezone));
            }
        }
    }

    /**
     * @return list<string>
     */
    public function productIds(): array
    {
        $ids = [];

        foreach ($this->products as $product) {
            $ids[] = $product->id();
        }

        return $ids;
    }
}
