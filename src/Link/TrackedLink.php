<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkActivity;

/**
 * A link as the suite knows it: declared or only seen, with what went through it in the window.
 */
final readonly class TrackedLink
{
    public function __construct(
        public Link $link,
        public LinkState $state,
        public bool $declared,
        public ?LinkActivity $activity = null,
    ) {
    }

    public static function of(?Link $declared, ?LinkActivity $activity): self
    {
        $link = $declared ?? $activity->link ?? throw new \InvalidArgumentException('A tracked link is declared, seen, or both.');
        $state = match (true) {
            null === $declared => LinkState::Undeclared,
            null === $activity || 0 === $activity->count => LinkState::Quiet,
            $activity->lastFailed() => LinkState::Blocked,
            default => LinkState::Flowing,
        };

        return new self($link, $state, null !== $declared, $activity);
    }

    public function key(): string
    {
        return $this->link->key();
    }

    /**
     * Whether something went through lately: the map draws moving trains.
     */
    public function moving(\DateTimeImmutable $now, int $seconds = 300): bool
    {
        $last = $this->activity?->lastAt;

        return null !== $last && $now->getTimestamp() - $last->getTimestamp() <= $seconds;
    }
}
