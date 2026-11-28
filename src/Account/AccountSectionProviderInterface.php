<?php

declare(strict_types=1);

namespace Switchyard\Kit\Account;

/**
 * Pages a product adds to the user's own area, next to My account: Flagman's notification settings, say.
 * The product serves the page on its own route under /switchyard/me/<id> and extends the shell. Implementations
 * are tagged switchyard.account_section automatically.
 */
interface AccountSectionProviderInterface
{
    /**
     * The product id, as ProductInterface::id() gives it: its sections show only to users who can open it.
     */
    public function product(): string;

    /**
     * @return iterable<AccountSection>
     */
    public function sections(): iterable;
}
