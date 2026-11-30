<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Psr\Log\LoggerInterface;
use Switchyard\Kit\Partner\PartnerDirectory;
use Switchyard\Kit\Suite\SuiteProducts;

/**
 * The yard plan as the overview and the partner pages show it: the links of the last hour, laid out.
 *
 * @phpstan-import-type Plan from YardPlan
 *
 * @experimental like the Link contracts
 */
final readonly class YardView
{
    public function __construct(
        private LinkRegistry $registry,
        private YardPlan $plan,
        private SuiteProducts $products,
        private ?PartnerDirectory $partners = null,
        private string $window = '1 hour',
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param list<string> $open the stations unfolded on request
     *
     * @return Plan|null null when the map cannot be drawn
     */
    public function suite(array $open = []): ?array
    {
        return $this->build($open, null);
    }

    /**
     * @return Plan|null
     */
    public function partner(string $key): ?array
    {
        return $this->build([], $key);
    }

    /**
     * @param list<string> $open
     *
     * @return Plan|null
     */
    private function build(array $open, ?string $partner): ?array
    {
        try {
            $tracked = $this->registry->tracked(new \DateTimeImmutable('-'.$this->window));
            $names = [];
            foreach ($this->registry->systems() as $system) {
                $names['system:'.$system->key] = $system->name;
            }
            // Partner names only when there is something to draw: reading them may hit the partner table.
            if (null !== $this->partners && [] !== $tracked) {
                foreach ($this->partners->keys() as $key) {
                    $names['partner:'.$key] = $this->partners->identity($key)->name;
                }
            }

            return $this->plan->build(
                $tracked,
                array_keys($this->products->all()),
                $open,
                $names,
                $partner,
            );
        } catch (\Throwable $exception) {
            $this->logger?->error('The yard plan could not be drawn: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);

            return null;
        }
    }
}
