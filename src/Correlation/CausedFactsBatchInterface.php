<?php

declare(strict_types=1);

namespace Switchyard\Kit\Correlation;

use Switchyard\Contracts\Correlation\CausedFact;
use Switchyard\Contracts\Reference\ObjectReference;

/**
 * Implemented next to switchyard-contracts' CausedFactsProviderInterface by a product that can answer for several
 * units of work at once: the activity page asks for every line it shows. Optional: without it, the product is asked
 * once per line.
 *
 * @internal between the packages of the suite, which must tolerate its absence: a host does not implement it
 */
interface CausedFactsBatchInterface
{
    /**
     * @param list<ObjectReference> $works
     *
     * @return array<string, list<CausedFact>> by unit of work ("product:type:id"), what factsFor() would answer for
     *                                         it; one this product knows nothing of may be left out
     */
    public function factsForEach(array $works): array;
}
