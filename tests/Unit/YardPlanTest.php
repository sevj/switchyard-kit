<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkActivity;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkKind;
use Switchyard\Kit\Link\TrackedLink;
use Switchyard\Kit\Link\YardPlan;

/**
 * @phpstan-import-type Plan from YardPlan
 */
final class YardPlanTest extends TestCase
{
    public function testAPartnerThatDeliversAndReceivesIsDrawnOnBothSides(): void
    {
        $plan = $this->plan();
        $sides = array_column($plan['sides'], 'inbound', 'node');

        self::assertTrue($sides['in:partner:carrier']);
        self::assertFalse($sides['out:partner:carrier']);
        foreach ($plan['tracks'] as $track) {
            self::assertNotSame(['…', '…'], array_column($track['between'], 'label'));
        }
    }

    public function testNoLabelCoversAStationAPartnerOrAnotherLabel(): void
    {
        // Past UNFOLD_UP_TO links the stations start folded: their tracks carry the labels.
        $plan = $this->plan(open: [], filler: YardPlan::UNFOLD_UP_TO);
        $boxes = [...array_column($plan['stations'], 'box'), ...array_column($plan['sides'], 'box')];
        $labels = [];
        foreach ($plan['tracks'] as $track) {
            if (!$track['labelled']) {
                continue;
            }
            $label = ['x' => $track['label']['x'] - 40, 'y' => $track['label']['y'] - 9, 'w' => 80, 'h' => 18];
            foreach ([...$boxes, ...$labels] as $box) {
                self::assertFalse(self::overlap($label, $box), \sprintf('The label of %s covers a box at %d,%d.', $track['id'], $box['x'], $box['y']));
            }
            $labels[] = $label;
        }
        self::assertNotSame([], $labels);
    }

    public function testMaintainingOrWatchingAProductIsABadgeOnItsStationNotATrack(): void
    {
        $tracked = [];
        foreach ([
            ['headway:job:task:fluxx.prune', 'product:fluxx', LinkKind::Schedules, 0],
            ['headway:job:task:tollbooth.poll', 'product:tollbooth', LinkKind::Schedules, 2],
            ['flagman:rule:3', 'tollbooth:source:payments', LinkKind::Watches, 0],
            ['headway:job:config:sync', 'fluxx:workflow:sync', LinkKind::Schedules, 0],
        ] as [$from, $to, $kind, $failures]) {
            $link = new Link(LinkEnd::fromString($from), LinkEnd::fromString($to), $kind, 'test');
            $tracked[$link->key()] = TrackedLink::of($link, new LinkActivity($link, 2, $failures, new \DateTimeImmutable('-5 minutes'), $failures > 0 ? new \DateTimeImmutable('-5 minutes') : null));
        }

        $plan = new YardPlan()->build($tracked, ['tollbooth', 'fluxx', 'headway', 'flagman'], []);
        $stations = array_column($plan['stations'], null, 'id');

        self::assertCount(1, $plan['tracks'], 'only Headway starting a workflow is a track');
        self::assertSame(['maintained', 'watched'], array_column($stations['tollbooth']['badges'], 'type'));
        self::assertTrue($stations['tollbooth']['badges'][0]['problem']);
        self::assertTrue($stations['tollbooth']['problem']);
        self::assertSame(['maintained'], array_column($stations['fluxx']['badges'], 'type'));
        self::assertFalse($stations['fluxx']['problem']);
        self::assertSame([], $stations['flagman']['rows'], 'a rule that only watches is no object of the plan');
        self::assertSame(['watched' => 1], $stations['flagman']['serves']);
        self::assertSame(['maintained' => 2], $stations['headway']['serves']);
        self::assertSame(4, $plan['links']);
        self::assertCount(1, $plan['problems']);
    }

    public function testAProductDeclaredAsAWholeCountsItsLinks(): void
    {
        $tracked = [];
        foreach ([
            ['product:depot', 'system:db', LinkKind::Calls],
            ['fluxx:workflow:import', 'system:db', LinkKind::Calls],
        ] as [$from, $to, $kind]) {
            $link = new Link(LinkEnd::fromString($from), LinkEnd::fromString($to), $kind, 'test');
            $tracked[$link->key()] = TrackedLink::of($link, new LinkActivity($link, 0, 0, null));
        }

        $stations = array_column(new YardPlan()->build($tracked, ['fluxx', 'depot'], [])['stations'], null, 'id');

        self::assertSame(1, $stations['depot']['links']);
        self::assertSame([], $stations['depot']['summary']);
        self::assertSame(0, $stations['fluxx']['links'], 'its link starts from one of its objects');
    }

    public function testEndsAreNamedNotWrittenAsReferences(): void
    {
        $plan = $this->plan();
        $names = [];
        foreach ($plan['tracks'] as $track) {
            foreach ($track['links'] as $item) {
                $names[] = $item['from']['label'];
                $names[] = $item['to']['label'];
            }
        }

        self::assertContains('Carrier Express', $names);
        self::assertContains('source carrier_acks', $names, 'an object no resolver knows: its type and id');
        self::assertNotContains('partner:carrier', $names);
    }

    /**
     * @param list<string> $open
     *
     * @return Plan
     */
    private function plan(array $open = ['tollbooth'], int $filler = 0): array
    {
        $tracked = [];
        foreach ([
            ['partner:carrier', 'tollbooth:source:carrier_acks', LinkKind::Delivers],
            ['tollbooth:source:carrier_acks', 'signalbox:channel:carrier', LinkKind::Answers],
            ['signalbox:channel:carrier', 'partner:carrier', LinkKind::Sends],
            ['tollbooth:source:orders', 'fluxx:workflow:import', LinkKind::Starts],
            ['partner:shop', 'tollbooth:source:orders', LinkKind::Delivers],
            ['fluxx:workflow:import', 'signalbox:client:crm', LinkKind::Calls],
            ['signalbox:client:crm', 'partner:crm', LinkKind::Sends],
            ['headway:job:import', 'fluxx:workflow:import', LinkKind::Schedules],
            ['headway:job:sync', 'fluxx:workflow:sync', LinkKind::Schedules],
            ['flagman:rule:1', 'product:fluxx', LinkKind::Watches],
            ...array_map(static fn (int $i): array => ['headway:job:n'.$i, 'fluxx:workflow:n'.$i, LinkKind::Schedules], $filler > 0 ? range(1, $filler) : [])] as [$from, $to, $kind]) {
            $link = new Link(LinkEnd::fromString($from), LinkEnd::fromString($to), $kind, 'test');
            $tracked[$link->key()] = TrackedLink::of($link, new LinkActivity($link, 2, 0, new \DateTimeImmutable('-5 minutes')));
        }

        return new YardPlan()->build($tracked, ['tollbooth', 'fluxx', 'signalbox', 'headway', 'flagman'], $open, ['partner:carrier' => 'Carrier Express']);
    }

    /**
     * @param array{x: int, y: int, w: int, h: int} $a
     * @param array{x: int, y: int, w: int, h: int} $b
     */
    private static function overlap(array $a, array $b): bool
    {
        return $a['x'] < $b['x'] + $b['w'] && $b['x'] < $a['x'] + $a['w'] && $a['y'] < $b['y'] + $b['h'] && $b['y'] < $a['y'] + $a['h'];
    }
}
