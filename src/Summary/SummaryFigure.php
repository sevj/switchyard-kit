<?php

declare(strict_types=1);

namespace Switchyard\Kit\Summary;

use Switchyard\Kit\Navigation\Tone;

/**
 * One figure of a product card, such as "Runs today 128" or "Errors 3" in red. Final, translated text.
 */
final readonly class SummaryFigure
{
    public function __construct(
        public string $label,
        public string $value,
        public ?Tone $tone = null,
        public ?string $url = null,
    ) {
    }
}
