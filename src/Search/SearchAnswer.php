<?php

declare(strict_types=1);

namespace Switchyard\Kit\Search;

/**
 * The suite search's answer: results by product then type, and the products left out.
 *
 * @internal
 */
final readonly class SearchAnswer
{
    /**
     * @param array<string, array<string, list<SearchResult>>> $groups by product id, then result type
     * @param list<string>                                     $late   products that ran past their time budget
     * @param list<string>                                     $failed products whose provider threw
     */
    public function __construct(
        public string $query,
        public array $groups,
        public array $late,
        public array $failed,
        public int $tookMs,
    ) {
    }

    public function count(): int
    {
        $count = 0;

        foreach ($this->groups as $types) {
            foreach ($types as $results) {
                $count += \count($results);
            }
        }

        return $count;
    }

    /**
     * The products named in the answer, whose marks the Ctrl K dialog shows.
     *
     * @return list<string>
     */
    public function products(): array
    {
        return array_values(array_unique([...array_keys($this->groups), ...$this->late, ...$this->failed]));
    }

    /**
     * @param array<string, string> $marks each product's mark as inline markup
     *
     * @return array<string, mixed>
     */
    public function toArray(array $marks = []): array
    {
        $groups = [];

        foreach ($this->groups as $product => $types) {
            foreach ($types as $type => $results) {
                $groups[] = [
                    'product' => $product,
                    'type' => $type,
                    'results' => array_map(static fn (SearchResult $result): array => [
                        'label' => $result->label,
                        'secondary' => $result->secondary,
                        'url' => $result->url,
                        'tone' => $result->tone?->value,
                    ], $results),
                ];
            }
        }

        return ['query' => $this->query, 'count' => $this->count(), 'groups' => $groups, 'late' => $this->late, 'failed' => $this->failed, 'took_ms' => $this->tookMs, 'marks' => (object) $marks];
    }
}
