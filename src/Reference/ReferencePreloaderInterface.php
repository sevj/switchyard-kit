<?php

declare(strict_types=1);

namespace Switchyard\Kit\Reference;

use Switchyard\Contracts\Reference\ObjectReference;

/**
 * Implemented next to ObjectReferenceResolverInterface or LinkCauseResolverInterface by a product that reads its
 * objects from a database: a page about to resolve many references gives them first, and the product reads its own
 * in one query instead of one per reference.
 *
 * Only a hint: resolve() and origin() give the same answer without it. What was read is kept for the request, so the
 * service is reset between two (kernel.reset). Optional.
 *
 * @internal between the packages of the suite, which must tolerate its absence: a host does not implement it
 */
interface ReferencePreloaderInterface
{
    /**
     * @param list<ObjectReference> $references of any product: the ones of other products are ignored
     */
    public function preload(array $references): void;
}
