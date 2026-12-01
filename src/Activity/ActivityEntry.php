<?php

declare(strict_types=1);

namespace Switchyard\Kit\Activity;

use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Kit\Navigation\Tone;

/**
 * Something that happened in a product, such as "catalog_sync failed" or "Key reporting-tool
 * rotated". Final, translated text.
 */
final readonly class ActivityEntry
{
    /**
     * @param ?string          $actor    who or what did it: a user's email, "cron", "api"
     * @param ?ObjectReference $subject  what the line is about (a Fluxx run): the activity page writes under it what
     *                                   the other products know it caused (switchyard-contracts 1.6)
     * @param ?ObjectReference $causedBy what the line belongs to (the run a Signalbox problem opened during): on the
     *                                   activity page, the line is folded into that object's line when both show
     */
    public function __construct(
        public \DateTimeImmutable $at,
        public string $text,
        public ?Tone $tone = null,
        public ?string $url = null,
        public ?string $actor = null,
        public ?ObjectReference $subject = null,
        public ?ObjectReference $causedBy = null,
    ) {
    }
}
