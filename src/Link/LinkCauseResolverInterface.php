<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Reference\ObjectReference;

/**
 * Implemented by a product whose runs cause exchanges, so traffic recorded with a run as its cause is counted
 * on the declared link: Fluxx turns "fluxx:step:<run>/<step>" into "fluxx:workflow:<code>", Headway turns
 * "headway:execution:<id>" into "headway:job:<id>". The registry asks it for the ends of the activity the
 * products report.
 *
 * @experimental like the Link contracts
 */
interface LinkCauseResolverInterface
{
    /**
     * The declared end this cause belongs to, or null when it is not this product's.
     */
    public function origin(ObjectReference $cause): ?LinkEnd;
}
