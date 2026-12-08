<?php

declare(strict_types=1);

namespace Switchyard\Kit\User;

use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Environment;
use Twig\Extension\CoreExtension;

/**
 * The time zone dates are shown in: the signed-in user's, else the application's (`switchyard.timezone`, else
 * Twig's, else PHP's). Only the display: the suite stores and computes in UTC. Set on Twig's `date` filter at each
 * request, so that every product's dates follow without a change to its templates.
 *
 * @internal
 */
final class DisplayTimezone implements ResetInterface
{
    private ?string $default = null;

    public function __construct(
        private readonly Environment $twig,
        private readonly ?TokenStorageInterface $tokens = null,
    ) {
    }

    public static function valid(string $timezone): bool
    {
        return \in_array($timezone, \DateTimeZone::listIdentifiers(), true);
    }

    /**
     * @return array<string, list<string>> the identifiers by region ("Europe" => ["Europe/Amsterdam", …])
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (\DateTimeZone::listIdentifiers() as $identifier) {
            $choices[explode('/', $identifier, 2)[0]][] = $identifier;
        }

        return $choices;
    }

    /**
     * The application's zone, before any user's: the one a user without a choice reads dates in.
     */
    public function default(): string
    {
        return $this->default ??= $this->core()->getTimezone()->getName();
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        // The firewall has run: the token, when there is one, holds the user as their provider refreshed them.
        $user = $this->tokens?->getToken()?->getUser();
        $timezone = $user instanceof User && null !== $user->timezone && self::valid($user->timezone) ? $user->timezone : $this->default();
        $this->core()->setTimezone($timezone);
    }

    /**
     * Back to the application's zone between two requests of a long-running process, before the next user's.
     */
    public function reset(): void
    {
        if (null !== $this->default) {
            $this->core()->setTimezone($this->default);
        }
    }

    private function core(): CoreExtension
    {
        return $this->twig->getExtension(CoreExtension::class);
    }
}
