<?php

declare(strict_types=1);

namespace Switchyard\Kit\Activity;

use Switchyard\Kit\Navigation\Tone;

/**
 * A line of the suite's activity page: an entry, what the products know it caused, and the entries folded into it.
 *
 * @internal
 */
final class ActivityRow
{
    /** @var list<array{product: string, text: string, tone: string, url: ?string}> */
    public array $facts = [];

    public function __construct(
        public readonly string $product,
        public readonly ActivityEntry $entry,
    ) {
    }

    /**
     * An entry that belongs to this line, shown as one of its facts.
     */
    public function fold(string $product, ActivityEntry $entry): void
    {
        $this->facts[] = ['product' => $product, 'text' => $entry->text, 'tone' => ($entry->tone ?? Tone::Neutral)->value, 'url' => $entry->url];
    }
}
