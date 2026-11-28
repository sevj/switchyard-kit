<?php

declare(strict_types=1);

namespace Switchyard\Kit\Attention;

/**
 * What needs someone's attention in a product right now, shown in the suite bar next to the search:
 * "2 critical" alerts from Flagman, say. Implementations are tagged switchyard.attention automatically.
 * The kit asks once per page, only the providers of the products the user can open.
 */
interface AttentionProviderInterface
{
    /**
     * The product id, as ProductInterface::id() gives it.
     */
    public function product(): string;

    /**
     * @return iterable<AttentionItem> items with a count of 0 are not shown
     */
    public function attention(): iterable;
}
