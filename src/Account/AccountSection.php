<?php

declare(strict_types=1);

namespace Switchyard\Kit\Account;

/**
 * A link to one page of the user's own area, listed on My account and in the suite bar's user menu.
 */
final readonly class AccountSection
{
    /**
     * @param string      $id          stable: "notifications"
     * @param string      $label       the final, translated text: "My notifications"
     * @param string|null $description one translated line shown on My account
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $url,
        public ?string $description = null,
    ) {
    }
}
