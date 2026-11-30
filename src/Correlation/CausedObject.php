<?php

declare(strict_types=1);

namespace Switchyard\Kit\Correlation;

use Switchyard\Contracts\Reference\ObjectReference;

/**
 * One object a product started because of another, with its page when a resolver knows it. Objects of one product
 * that read the same and come from the same cause (36 calls to one endpoint) are one CausedObject: the most recent
 * stands for them, `count` says how many there are, `more` that there are at least that many, and `listUrl` leads to
 * the product's page listing them all, when it has one.
 */
final readonly class CausedObject
{
    public function __construct(
        public ObjectReference $reference,
        public string $label,
        public ?string $url,
        public int $count = 1,
        public bool $more = false,
        public ?string $listUrl = null,
    ) {
    }

    public function product(): string
    {
        return $this->reference->product;
    }
}
