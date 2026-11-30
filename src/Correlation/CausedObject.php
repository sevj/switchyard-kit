<?php

declare(strict_types=1);

namespace Switchyard\Kit\Correlation;

use Switchyard\Contracts\Reference\ObjectReference;

/**
 * One object a product started because of another, with its page when a resolver knows it.
 */
final readonly class CausedObject
{
    public function __construct(
        public ObjectReference $reference,
        public string $label,
        public ?string $url,
    ) {
    }

    public function product(): string
    {
        return $this->reference->product;
    }
}
