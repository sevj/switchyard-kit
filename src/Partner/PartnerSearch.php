<?php

declare(strict_types=1);

namespace Switchyard\Kit\Partner;

use Switchyard\Kit\Search\SearchProviderInterface;
use Switchyard\Kit\Search\SearchQuery;
use Switchyard\Kit\Search\SearchResult;
use Switchyard\Kit\Suite\SuiteProducts;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Partners in the suite search, by key or name.
 *
 * @internal
 */
final readonly class PartnerSearch implements SearchProviderInterface
{
    public function __construct(
        private PartnerDirectory $partners,
        private UrlGeneratorInterface $urls,
        private ?TranslatorInterface $translator = null,
    ) {
    }

    public function product(): string
    {
        return SuiteProducts::KIT;
    }

    public function search(SearchQuery $query): iterable
    {
        $text = mb_strtolower(trim($query->text));
        if ('' === $text) {
            return;
        }

        $type = $this->translator?->trans('shell.nav.partners', [], 'switchyard') ?? 'Partners';
        $found = 0;
        foreach ($this->partners->keys() as $key) {
            if ($found >= $query->limit || $query->expired()) {
                return;
            }
            $identity = $this->partners->identity($key);
            if (!str_contains($key, $text) && !str_contains(mb_strtolower($identity->name), $text)) {
                continue;
            }
            ++$found;
            yield new SearchResult($type, $identity->name, $this->urls->generate('switchyard_partner', ['key' => $key]), $key === $identity->name ? null : $key);
        }
    }
}
