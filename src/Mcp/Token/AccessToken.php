<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Token;

/**
 * A personal access token, as stored: its secret is only a hash. The token itself is shown once, at creation.
 */
final readonly class AccessToken
{
    public function __construct(
        /** The public part of the token, its first characters after "sy_": shown in lists to tell tokens apart. */
        public string $id,
        public int $userId,
        public string $name,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $expiresAt,
        public ?\DateTimeImmutable $lastUsedAt = null,
    ) {
    }

    public function expired(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }
}
