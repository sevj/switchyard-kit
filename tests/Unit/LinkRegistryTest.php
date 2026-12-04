<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkActivity;
use Switchyard\Contracts\Link\LinkActivityProviderInterface;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkKind;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Kit\Link\LinkCauseResolverInterface;
use Switchyard\Kit\Link\LinkRegistry;
use Switchyard\Kit\Reference\ReferencePreloaderInterface;

final class LinkRegistryTest extends TestCase
{
    public function testTheActivityOfAWindowIsReadOnceUntilTheRegistryIsReset(): void
    {
        $runs = new RunActivity(['1']);
        $registry = new LinkRegistry([], [$runs]);
        $hour = new \DateTimeImmutable('2026-12-01 10:00:05 UTC');

        $registry->activity($hour);
        $registry->tracked($hour->modify('+20 seconds'));
        self::assertSame(1, $runs->read, 'the checks, the signals and the page ask for the same hour');

        $registry->activity($hour->modify('-1 day'));
        self::assertSame(2, $runs->read, 'another window');

        $registry->reset();
        $registry->activity($hour);
        self::assertSame(3, $runs->read);
    }

    public function testTheCausesAreGivenTogetherBeforeTheyAreResolved(): void
    {
        $resolver = new RunResolver();
        $registry = new LinkRegistry([], [new RunActivity(['1', '2', '3'])], causeResolvers: [$resolver]);

        $activity = $registry->activity(new \DateTimeImmutable('-1 hour'));

        self::assertSame([['alpha:run:1', 'alpha:run:2', 'alpha:run:3']], $resolver->preloaded);
        self::assertSame(['alpha:workflow:import|calls|partner:acme'], array_keys($activity));
        self::assertSame(3, $activity['alpha:workflow:import|calls|partner:acme']->count);
    }

    public function testAPreloadThatFailsLeavesTheCausesToBeResolvedOneByOne(): void
    {
        $registry = new LinkRegistry([], [new RunActivity(['1', '2'])], causeResolvers: [new RunResolver(fails: true)]);

        self::assertSame(['alpha:workflow:import|calls|partner:acme'], array_keys($registry->activity(new \DateTimeImmutable('-1 hour'))));
    }
}

/**
 * One call to acme per run.
 */
final class RunActivity implements LinkActivityProviderInterface
{
    public int $read = 0;

    /** @param list<string> $runs */
    public function __construct(private readonly array $runs)
    {
    }

    public function activity(\DateTimeImmutable $since): iterable
    {
        ++$this->read;
        foreach ($this->runs as $run) {
            yield new LinkActivity(new Link(LinkEnd::fromString('alpha:run:'.$run), LinkEnd::partner('acme'), LinkKind::Calls, 'alpha'), 1, 0, $since, null);
        }
    }
}

final class RunResolver implements LinkCauseResolverInterface, ReferencePreloaderInterface
{
    /** @var list<list<string>> */
    public array $preloaded = [];

    public function __construct(private readonly bool $fails = false)
    {
    }

    public function preload(array $references): void
    {
        if ($this->fails) {
            throw new \RuntimeException('The database is down.');
        }
        $this->preloaded[] = array_map(strval(...), $references);
    }

    public function origin(ObjectReference $cause): LinkEnd
    {
        return LinkEnd::fromString('alpha:workflow:import');
    }
}
