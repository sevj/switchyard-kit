<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Token;

use Switchyard\Kit\User\UserStore;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Reads the personal access token of the MCP firewall's `access_token` authenticator:
 *
 *     switchyard_mcp:
 *         pattern: ^/switchyard/mcp
 *         stateless: true
 *         provider: switchyard_users
 *         access_token:
 *             token_handler: Switchyard\Kit\Mcp\Token\TokenHandler
 */
final readonly class TokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private AccessTokens $tokens,
        private UserStore $users,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $userId = $this->tokens->verify($accessToken);
        $user = null === $userId ? null : $this->users->find($userId);
        if (null === $user || !$user->enabled) {
            throw new BadCredentialsException('Invalid or expired access token.');
        }

        return new UserBadge($user->email);
    }
}
