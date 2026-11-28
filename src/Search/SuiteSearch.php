<?php

declare(strict_types=1);

namespace Switchyard\Kit\Search;

use Psr\Log\LoggerInterface;
use Switchyard\Kit\Suite\SuiteProducts;

/**
 * One search across the products the user can open (suite.md 3.3): each provider gets a limit and a
 * time budget, and one still busy when its budget runs out is left out of the answer.
 *
 * @internal
 */
final readonly class SuiteSearch
{
    public const int MIN_LENGTH = 2;
    public const int MAX_LABEL = 80;
    public const int TYPES_PER_PRODUCT = 3;

    /**
     * @param iterable<SearchProviderInterface> $providers
     */
    public function __construct(
        private iterable $providers,
        private SuiteProducts $products,
        private int $budgetMs = 250,
        private int $limit = 5,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function search(string $text): SearchAnswer
    {
        $text = trim($text);
        $started = SearchQuery::now();

        if (mb_strlen($text) < self::MIN_LENGTH) {
            return new SearchAnswer($text, [], [], [], 0);
        }

        $groups = [];
        $late = [];
        $failed = [];

        foreach ($this->providers as $provider) {
            $product = $provider->product();

            // The kit's own results (users) carry the suite's id; the provider checks the role itself.
            if (!$this->products->canOpen($product) && SuiteProducts::KIT !== $product) {
                continue;
            }

            // The limit applies to each type, so one busy type (endpoints) can't hide the others (models,
            // keys); a product still shows three types' worth at most.
            $query = SearchQuery::within($text, $this->limit * self::TYPES_PER_PRODUCT, $this->budgetMs);
            $count = 0;
            $perType = [];

            try {
                foreach ($provider->search($query) as $result) {
                    if ($query->expired()) {
                        $late[] = $product;
                        unset($groups[$product]);

                        continue 2;
                    }

                    $perType[$result->type] ??= 0;

                    if ($perType[$result->type] >= $this->limit) {
                        continue;
                    }

                    ++$perType[$result->type];
                    $groups[$product][$result->type][] = self::tidy($result);

                    if (++$count >= $query->limit) {
                        break;
                    }
                }

                if ($query->expired()) {
                    $late[] = $product;
                    unset($groups[$product]);
                }
            } catch (\Throwable $exception) {
                $failed[] = $product;
                unset($groups[$product]);
                $this->logger?->error('The search provider of {product} failed: {message}', ['product' => $product, 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        return new SearchAnswer($text, $groups, array_values(array_unique($late)), array_values(array_unique($failed)), (int) round((SearchQuery::now() - $started) * 1000));
    }

    private static function tidy(SearchResult $result): SearchResult
    {
        $label = trim($result->label);

        if (mb_strlen($label) > self::MAX_LABEL) {
            $label = rtrim(mb_substr($label, 0, self::MAX_LABEL - 1)).'…';
        }

        $secondary = null === $result->secondary ? null : trim(strtok($result->secondary, "\r\n") ?: '');

        return new SearchResult($result->type, $label, $result->url, '' === $secondary ? null : $secondary, $result->tone);
    }
}
