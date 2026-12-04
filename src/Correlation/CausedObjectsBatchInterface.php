<?php

declare(strict_types=1);

namespace Switchyard\Kit\Correlation;

use Switchyard\Contracts\Reference\ObjectReference;

/**
 * Implemented next to switchyard-contracts' CausedObjectsProviderInterface by a product that can answer for several
 * causes at once: the "Started" block of a run asks for the run and each of its steps. Optional: without it, the
 * product is asked once per cause.
 *
 * @internal between the packages of the suite, which must tolerate its absence: a host does not implement it
 */
interface CausedObjectsBatchInterface
{
    /**
     * @param list<ObjectReference> $causes
     *
     * @return array<string, list<ObjectReference>> by cause ("product:type:id"), what causedBy() would answer for it:
     *                                              at most $limit each, most recent first; a cause that started
     *                                              nothing may be left out
     */
    public function causedByEach(array $causes, int $limit = 20): array;
}
