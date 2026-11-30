<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Kit\Partner\PartnerDirectory;

/**
 * The tracks of one object, for the "Tracks" block on its page (sy_links()): what arrives at it and what
 * leaves it, each with the other end named and the state of the last hour.
 *
 * @phpstan-import-type Name from LinkNames
 *
 * @phpstan-type Line array{kind: string, other: Name, state: string, count: int, failed: int, lastAt: ?\DateTimeImmutable, label: ?string}
 *
 * @experimental like the Link contracts
 */
final readonly class LinkBlock
{
    public function __construct(
        private LinkRegistry $registry,
        private LinkNames $names,
        private ?PartnerDirectory $partners = null,
        private string $window = '1 hour',
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param list<string> $references the object, and other ends that are the same object seen by another product
     *
     * @return array{incoming: list<Line>, outgoing: list<Line>}|null null when it has no link
     */
    public function of(array $references): ?array
    {
        try {
            $ends = array_map(static fn (string $reference): string => (string) LinkEnd::fromString($reference), $references);
            $incoming = [];
            $outgoing = [];
            $names = null;
            foreach ($this->registry->tracked(new \DateTimeImmutable('-'.$this->window)) as $tracked) {
                $link = $tracked->link;
                $in = \in_array((string) $link->to, $ends, true);
                $out = \in_array((string) $link->from, $ends, true);
                if (!$in && !$out) {
                    continue;
                }
                $names ??= $this->partnerNames();
                $line = [
                    'kind' => $link->kind->value,
                    'other' => $this->names->name($in ? $link->from : $link->to, $names),
                    'state' => $tracked->state->value,
                    'count' => $tracked->activity->count ?? 0,
                    'failed' => $tracked->activity->failed ?? 0,
                    'lastAt' => $tracked->activity?->lastAt,
                    'label' => $link->label,
                ];
                $in ? $incoming[] = $line : $outgoing[] = $line;
            }
        } catch (\Throwable $exception) {
            $this->logger?->error('The tracks of {references} could not be read: {message}', ['references' => implode(', ', $references), 'message' => $exception->getMessage(), 'exception' => $exception]);

            return null;
        }

        if ([] === $incoming && [] === $outgoing) {
            return null;
        }
        usort($incoming, self::order(...));
        usort($outgoing, self::order(...));

        return ['incoming' => $incoming, 'outgoing' => $outgoing];
    }

    /**
     * The "#[Link]" targets declared on a class: what a step, a handler or a command reaches by its own code.
     *
     * @return list<string>
     */
    public function declaredOn(string $class): array
    {
        return $this->registry->attributeTargets($class);
    }

    /**
     * @param Line $a
     * @param Line $b
     */
    private static function order(array $a, array $b): int
    {
        return [$a['kind'], $a['other']['label']] <=> [$b['kind'], $b['other']['label']];
    }

    /**
     * @return array<string, string>
     */
    private function partnerNames(): array
    {
        $names = [];
        foreach ($this->registry->systems() as $system) {
            $names['system:'.$system->key] = $system->name;
        }
        if (null !== $this->partners) {
            foreach ($this->partners->keys() as $key) {
                $names['partner:'.$key] = $this->partners->identity($key)->name;
            }
        }

        return $names;
    }
}
