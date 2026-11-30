<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Kit\Navigation\Tone;

/**
 * Where a link stands, from its declaration and what went through it (links.md, section 2).
 */
enum LinkState: string
{
    /** Declared, seen, the last exchange went through. */
    case Flowing = 'flowing';
    /** Declared, nothing seen in the window: not an error (a monthly export). */
    case Quiet = 'quiet';
    /** Declared, seen, the last exchange failed. */
    case Blocked = 'blocked';
    /** Seen, not declared: an anomaly. */
    case Undeclared = 'undeclared';

    public function severity(): int
    {
        return match ($this) {
            self::Flowing, self::Quiet => 0,
            self::Blocked, self::Undeclared => 2,
        };
    }

    public function problem(): bool
    {
        return $this->severity() > 0;
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Flowing => Tone::Ok,
            self::Quiet => Tone::Neutral,
            self::Blocked, self::Undeclared => Tone::Bad,
        };
    }

    /**
     * @param iterable<self> $states
     */
    public static function worst(iterable $states): self
    {
        $order = [self::Quiet, self::Flowing, self::Blocked, self::Undeclared];
        $worst = 0;
        $any = false;

        foreach ($states as $state) {
            $any = true;
            $worst = max($worst, (int) array_search($state, $order, true));
        }

        return $any ? $order[$worst] : self::Quiet;
    }
}
