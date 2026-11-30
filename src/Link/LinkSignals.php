<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\AlertAttribute;
use Switchyard\Contracts\Signal\AlertType;
use Switchyard\Contracts\Signal\AlertTypeProviderInterface;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Switchyard\Contracts\Signal\SignalState;
use Switchyard\Contracts\Signal\SignalStateProviderInterface;

/**
 * The signal "switchyard.link.undeclared": traffic was seen on a link nobody declared, in the last hour. A
 * state, so the alert resolves once the link is declared or the traffic stops.
 *
 * @experimental like the Link contracts
 */
final readonly class LinkSignals implements AlertTypeProviderInterface, SignalStateProviderInterface
{
    public const string UNDECLARED = 'switchyard.link.undeclared';

    public function __construct(
        private LinkRegistry $registry,
        private string $window = '1 hour',
    ) {
    }

    public function alertTypes(): array
    {
        return [new AlertType(
            self::UNDECLARED,
            SignalKind::State,
            'links.signal.undeclared',
            'switchyard',
            [new AlertAttribute('product', 'links.signal.product'), new AlertAttribute('kind', 'links.signal.kind')],
            suggestedSeverity: Severity::Warning,
            description: 'links.signal.undeclared_help',
        )];
    }

    public function states(): iterable
    {
        foreach ($this->registry->tracked(new \DateTimeImmutable('-'.$this->window)) as $tracked) {
            if ($tracked->declared) {
                continue;
            }

            yield new SignalState(
                self::UNDECLARED,
                new ObjectReference('switchyard', 'link', $tracked->key()),
                \sprintf('Undeclared link: %s (%d in the last %s).', LinkChecker::describe($tracked->link), $tracked->activity->count ?? 0, $this->window),
                ['product' => $tracked->link->from->owner() ?? $tracked->link->to->owner() ?? 'host', 'kind' => $tracked->link->kind->value],
                since: $tracked->activity?->lastAt,
            );
        }
    }
}
