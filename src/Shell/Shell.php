<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

use Switchyard\Kit\Account\AccountSection;
use Switchyard\Kit\Attention\AttentionItem;

/**
 * What the shell template renders: the current product, its menu and the installed products.
 *
 * @internal
 */
final readonly class Shell
{
    /**
     * @param list<ShellProduct>   $products        the products the current user can open
     * @param list<ShellSection>   $sections
     * @param list<AttentionItem>  $attention       what needs attention in the products the user can open
     * @param list<AccountSection> $accountSections the products' pages of the user's own area
     * @param ?string              $languageHref    where the language buttons post, null when the choice can't be kept
     * @param ?string              $language        the language chosen, null to follow the browser
     */
    public function __construct(
        public ShellProduct $product,
        public array $products,
        public int $installed,
        public array $sections,
        public string $environment,
        public string $symfonyVersion,
        public ?string $user = null,
        public ?string $accountHref = null,
        public ?string $logoutHref = null,
        public ?string $overviewHref = null,
        public ?string $searchHref = null,
        public array $attention = [],
        public array $accountSections = [],
        public ?string $languageHref = null,
        public ?string $language = null,
    ) {
    }

    /**
     * The suite bar and the product launcher appear from two installed products, whatever the user can open.
     */
    public function suite(): bool
    {
        return $this->installed > 1;
    }

    /**
     * A long menu gets a field that filters its entries.
     */
    public function filterable(): bool
    {
        return array_sum(array_map(static fn (ShellSection $section): int => $section->count(), $this->sections)) > self::FILTER_FROM;
    }

    /** From this many entries, the menu can be filtered. */
    public const int FILTER_FROM = 15;
}
