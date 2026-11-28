<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\AccessMapInterface;

/**
 * Tells whether the current user may open a URL, by asking the host's own access_control rules, as
 * the firewall would. Products declare nothing: a product the user can't open is simply not listed.
 * Without the security component, every URL is open.
 *
 * @internal
 */
final readonly class ProductAccess
{
    public function __construct(
        private RequestStack $requests,
        private ?AccessMapInterface $accessMap = null,
        private ?AccessDecisionManagerInterface $decisions = null,
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    public function canOpen(string $url): bool
    {
        if (null === $this->accessMap || null === $this->decisions) {
            return true;
        }

        $current = $this->requests->getCurrentRequest();
        $request = Request::create($url, 'GET', server: null === $current ? [] : $current->server->all());
        [$attributes] = $this->accessMap->getPatterns($request);

        if (null === $attributes || [] === $attributes || [AuthenticatedVoter::PUBLIC_ACCESS] === $attributes) {
            return true;
        }

        $token = $this->tokens?->getToken() ?? new NullToken();

        // An access_control rule with several roles lets in whoever has one of them.
        foreach ($attributes as $attribute) {
            if ($this->decisions->decide($token, [$attribute], $request)) {
                return true;
            }
        }

        return false;
    }
}
