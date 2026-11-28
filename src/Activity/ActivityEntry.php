<?php

declare(strict_types=1);

namespace Switchyard\Kit\Activity;

use Switchyard\Kit\Navigation\Tone;

/**
 * Something that happened in a product, such as "catalog_sync failed" or "Key reporting-tool
 * rotated". Final, translated text.
 */
final readonly class ActivityEntry
{
    /**
     * @param ?string $actor who or what did it: a user's email, "cron", "api"
     */
    public function __construct(
        public \DateTimeImmutable $at,
        public string $text,
        public ?Tone $tone = null,
        public ?string $url = null,
        public ?string $actor = null,
    ) {
    }
}
