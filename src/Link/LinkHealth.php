<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Kit\Health\HealthCheck;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Health\HealthStatus;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The suite's own health check on its links: the links blocked and the undeclared traffic of the last hour,
 * each named with the object that made it (links.md, section 4).
 *
 * @experimental like the Link contracts
 */
final readonly class LinkHealth implements HealthCheckProviderInterface
{
    public function __construct(
        private LinkRegistry $registry,
        private ?TranslatorInterface $translator = null,
        private ?string $mapUrl = null,
        private string $window = '1 hour',
    ) {
    }

    public function product(): string
    {
        return HealthReport::SUITE;
    }

    public function checks(): iterable
    {
        $tracked = $this->registry->tracked(new \DateTimeImmutable('-'.$this->window));
        // A host without any link has nothing to check here.
        if ([] === $tracked) {
            return;
        }
        $undeclared = array_filter($tracked, static fn (TrackedLink $link): bool => LinkState::Undeclared === $link->state);
        $blocked = array_filter($tracked, static fn (TrackedLink $link): bool => LinkState::Blocked === $link->state);

        yield new HealthCheck(
            'links.undeclared',
            $this->trans('links.health.undeclared', [], 'Undeclared links'),
            [] === $undeclared ? HealthStatus::Ok : HealthStatus::Warning,
            [] === $undeclared
                ? $this->trans('links.health.all_declared', ['%count%' => \count($tracked)], 'Every link seen is declared.')
                : implode(' · ', array_map(static fn (TrackedLink $link): string => LinkChecker::describe($link->link), $undeclared)),
            $this->mapUrl,
        );

        yield new HealthCheck(
            'links.blocked',
            $this->trans('links.health.blocked', [], 'Blocked links'),
            [] === $blocked ? HealthStatus::Ok : HealthStatus::Warning,
            [] === $blocked
                ? $this->trans('links.health.none_blocked', [], 'The last exchange went through on every link.')
                : implode(' · ', array_map(static fn (TrackedLink $link): string => LinkChecker::describe($link->link), $blocked)),
            $this->mapUrl,
        );
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function trans(string $key, array $parameters, string $fallback): string
    {
        return $this->translator?->trans($key, $parameters, 'switchyard') ?? strtr($fallback, $parameters);
    }
}
