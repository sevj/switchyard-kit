<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Contracts\Link\LinkEnd;

/**
 * Implemented by a product that runs the host's classes, so a #[Link] attribute without "from" starts from
 * what runs the class: Fluxx gives the workflows that use a step, Tollbooth the sources a handler serves,
 * Headway the jobs that run a command.
 *
 * @experimental like the Link contracts
 */
interface LinkOriginProviderInterface
{
    /**
     * @param class-string $class
     *
     * @return iterable<LinkEnd> nothing when this product does not run the class
     */
    public function origins(string $class): iterable;
}
