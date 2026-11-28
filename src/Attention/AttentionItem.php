<?php

declare(strict_types=1);

namespace Switchyard\Kit\Attention;

use Switchyard\Kit\Navigation\Tone;

/**
 * One thing to look at, shown as a dot in its tone and a label, linking to where it is handled.
 */
final readonly class AttentionItem
{
    /**
     * @param string $id    stable within the product: "critical", "warning"
     * @param string $label the final, translated text: "2 critical"
     */
    public function __construct(
        public string $id,
        public string $label,
        public int $count,
        public Tone $tone,
        public ?string $url = null,
    ) {
    }
}
