<?php

declare(strict_types=1);

namespace Switchyard\Kit\Search;

use Switchyard\Kit\Navigation\Tone;

/**
 * One result of the suite search. Final, translated text; the kit cuts the label to 80 characters and
 * the secondary line to one line.
 */
final readonly class SearchResult
{
    /**
     * @param string $type the group heading the result shows under, such as "Workflows" or "Runs"
     */
    public function __construct(
        public string $type,
        public string $label,
        public string $url,
        public ?string $secondary = null,
        public ?Tone $tone = null,
    ) {
    }
}
