<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Correlation\CausedFact;
use Switchyard\Contracts\Correlation\CausedFactsProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Kit\Activity\ActivityEntry;
use Switchyard\Kit\Activity\ActivityFeed;
use Switchyard\Kit\Activity\ActivityRow;
use Switchyard\Kit\Activity\PagedActivityProviderInterface;
use Switchyard\Kit\Correlation\CausedFactsBatchInterface;
use Switchyard\Kit\Navigation\Tone;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\Suite\SuiteProducts;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class ActivityFeedTest extends TestCase
{
    public function testAPageNeverCutsThroughASecondAndTheNextOneStartsWithIt(): void
    {
        // Five entries in the same second, two pages of three: none is lost between them.
        $provider = self::provider(['12:00:09', '12:00:07', '12:00:07', '12:00:07', '12:00:07', '12:00:07', '12:00:01']);

        $first = (new ActivityFeed(self::products(), [$provider]))->page(null, null, false, 3);
        self::assertSame(['12:00:09'], self::times($first['rows']));
        self::assertSame('12:00:08', $first['next']?->format('H:i:s'));

        $second = (new ActivityFeed(self::products(), [$provider]))->page($first['next'], null, false, 3);
        self::assertSame(['12:00:07', '12:00:07', '12:00:07', '12:00:07', '12:00:07'], self::times($second['rows']), 'a whole page within one second is shown as it is');
        self::assertSame('12:00:07', $second['next']?->format('H:i:s'), 'then what happened before that second');
    }

    public function testTheProductsAreAskedForWhatNeedsAttentionOnly(): void
    {
        $provider = self::provider(['12:00:09']);

        (new ActivityFeed(self::products(), [$provider]))->page(null, null, true);

        self::assertSame([[null, ActivityFeed::PAGE + 1, true]], $provider->asked);
    }

    public function testAProductThatAnswersForSeveralLinesIsAskedForItsFactsOnce(): void
    {
        $facts = new BatchFacts();

        $page = (new ActivityFeed(self::products(), [new SecondsActivity(['12:00:09', '12:00:07'], 'run')], [$facts]))->page();

        self::assertSame([['alpha:run:0', 'alpha:run:1']], $facts->asked);
        self::assertSame(['facts of 0'], array_column($page['rows'][0]->facts, 'text'));
        self::assertSame([], $page['rows'][1]->facts);
    }

    /**
     * @param list<string> $times
     */
    private static function provider(array $times): SecondsActivity
    {
        return new SecondsActivity($times);
    }

    private static function products(): SuiteProducts
    {
        $alpha = new class implements ProductInterface {
            public function id(): string
            {
                return 'alpha';
            }

            public function name(): string
            {
                return 'Alpha';
            }

            public function version(): string
            {
                return '1.0';
            }

            public function homeRoute(): string
            {
                return 'alpha_home';
            }

            public function mark(): string
            {
                return '<svg></svg>';
            }

            public function tagline(): ?string
            {
                return null;
            }
        };
        $urls = new class implements UrlGeneratorInterface {
            public function setContext(\Symfony\Component\Routing\RequestContext $context): void
            {
            }

            public function getContext(): \Symfony\Component\Routing\RequestContext
            {
                return new \Symfony\Component\Routing\RequestContext();
            }

            /** @param array<string, mixed> $parameters */
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return '/'.$name;
            }
        };

        return new SuiteProducts([$alpha], $urls);
    }

    /**
     * @param list<ActivityRow> $rows
     *
     * @return list<string>
     */
    private static function times(array $rows): array
    {
        return array_map(static fn (ActivityRow $row): string => $row->entry->at->format('H:i:s'), $rows);
    }
}

/**
 * Alpha's entries at the given times of a day, page by page.
 */
final class SecondsActivity implements PagedActivityProviderInterface
{
    /** @var list<array{?\DateTimeImmutable, int, bool}> */
    public array $asked = [];

    /** @param list<string> $times */
    public function __construct(private readonly array $times, private readonly ?string $subject = null)
    {
    }

    public function product(): string
    {
        return 'alpha';
    }

    public function recent(int $limit): iterable
    {
        return $this->page(null, $limit);
    }

    public function page(?\DateTimeImmutable $before, int $limit, bool $attention = false): iterable
    {
        $this->asked[] = [$before, $limit, $attention];
        $entries = [];
        foreach ($this->times as $i => $time) {
            $at = new \DateTimeImmutable('2026-12-01 '.$time.' UTC');
            if (null === $before || $at < $before) {
                $entries[] = new ActivityEntry($at, 'entry '.$i, Tone::Bad, subject: null === $this->subject ? null : new ObjectReference('alpha', $this->subject, (string) $i));
            }
        }

        return \array_slice($entries, 0, $limit);
    }
}

final class BatchFacts implements CausedFactsProviderInterface, CausedFactsBatchInterface
{
    /** @var list<list<string>> */
    public array $asked = [];

    public function product(): string
    {
        return 'alpha';
    }

    public function factsFor(ObjectReference $work): array
    {
        throw new \LogicException('Asked one by one.');
    }

    public function factsForEach(array $works): array
    {
        $this->asked[] = array_map(strval(...), $works);

        return ['alpha:run:0' => [new CausedFact('facts of 0')]];
    }
}
