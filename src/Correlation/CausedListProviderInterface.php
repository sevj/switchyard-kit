<?php

declare(strict_types=1);

namespace Switchyard\Kit\Correlation;

/**
 * Implemented by a product that lists, on one of its own pages, everything one cause started: the "see all" of the
 * "Started" block (sy_caused()) when a cause started many of its objects. Tagged switchyard.caused_list_provider
 * automatically. Optional: without it, the block shows how many there are and links to the most recent.
 */
interface CausedListProviderInterface
{
    /**
     * The product whose objects the list shows, as in its references ("signalbox").
     */
    public function product(): string;

    /**
     * The page listing what $cause started, given as a "product:type:id" reference, or null when the product has
     * no such page.
     */
    public function causedListUrl(string $cause): ?string;
}
