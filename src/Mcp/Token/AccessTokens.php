<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Token;

use Switchyard\Kit\User\User;
use Switchyard\Kit\User\UserRuleException;

/**
 * The personal access tokens an agent sends to the suite's MCP endpoint, "Authorization: Bearer sy_…". A token acts
 * as its user, with the user's access at the time of each call. Its secret is kept only as a SHA-256 hash: a token
 * is a long random string, so a slow password hash would add nothing.
 */
final readonly class AccessTokens
{
    public const int DEFAULT_DAYS = 90;
    public const int MAX_DAYS = 365;
    public const int MAX_PER_USER = 10;

    public function __construct(
        private AccessTokenStore $store,
    ) {
    }

    /**
     * @return array{AccessToken, string} the token, and its full value to show once
     *
     * @throws UserRuleException when the name is empty, the duration out of range, or the user has too many tokens
     */
    public function create(User $user, string $name, int $days = self::DEFAULT_DAYS, ?\DateTimeImmutable $now = null): array
    {
        if (null === $user->id) {
            throw new \LogicException('A token belongs to a stored user.');
        }
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > 100) {
            throw new UserRuleException('token.error.name');
        }
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new UserRuleException('token.error.days');
        }
        if (\count($this->store->ofUser($user->id)) >= self::MAX_PER_USER) {
            throw new UserRuleException('token.error.too_many');
        }

        $now = ($now ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone('UTC'));
        $id = bin2hex(random_bytes(6));
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $token = new AccessToken($id, $user->id, $name, $now, $now->modify(\sprintf('+%d days', $days)));
        $this->store->insert($token, hash('sha256', $secret));

        return [$token, 'sy_'.$id.'_'.$secret];
    }

    /**
     * @return list<AccessToken>
     */
    public function of(User $user): array
    {
        return null === $user->id ? [] : $this->store->ofUser($user->id);
    }

    /**
     * Revokes one of the user's tokens; a suite admin may revoke anyone's.
     */
    public function revoke(User $by, string $id): void
    {
        $found = $this->store->find($id);
        if (null === $found) {
            return;
        }
        if ($found[0]->userId !== $by->id && !$by->suiteAdmin) {
            throw new UserRuleException('token.error.not_yours');
        }
        $this->store->delete($id);
    }

    public function revokeAllOf(int $userId): void
    {
        $this->store->deleteOfUser($userId);
    }

    /**
     * The user id of a token still valid, or null: a malformed, unknown, wrong or expired token reads the same.
     */
    public function verify(string $token, ?\DateTimeImmutable $now = null): ?int
    {
        if (1 !== preg_match('/^sy_([0-9a-f]{12})_([A-Za-z0-9_-]{43})$/', $token, $match)) {
            return null;
        }
        $found = $this->store->find($match[1]);
        if (null === $found || !hash_equals($found[1], hash('sha256', $match[2]))) {
            return null;
        }
        [$stored] = $found;
        $now = ($now ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone('UTC'));
        if ($stored->expired($now)) {
            return null;
        }
        // One write a minute at most, however many calls the agent makes.
        if (null === $stored->lastUsedAt || $now->getTimestamp() - $stored->lastUsedAt->getTimestamp() >= 60) {
            $this->store->touch($stored->id, $now);
        }

        return $stored->userId;
    }
}
