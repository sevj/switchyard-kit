<?php

declare(strict_types=1);

namespace Switchyard\Kit\Summary;

use Switchyard\Kit\Navigation\Tone;

/**
 * One line of a product card, such as "catalog_sync failed" or "Next run". Final, translated text; the
 * kit shows $at as a time next to it.
 */
final readonly class SummaryLine
{
    public function __construct(
        public string $text,
        public ?Tone $tone = null,
        public ?string $url = null,
        public ?\DateTimeImmutable $at = null,
    ) {
    }
}
