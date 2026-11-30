<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkEndType;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;

/**
 * Lays out the yard plan (links.md, section 6): the products as stations at fixed places that follow the
 * flow, the partners and the host's systems on the side their links come from, one track per pair of
 * stations, each with its links, its worst state and moving trains when traffic was seen lately.
 *
 * A station is folded (one box) or open (one row per object, each with its own tracks). Positions are
 * computed here; the template only draws.
 *
 * @phpstan-type Box array{x: int, y: int, w: int, h: int}
 * @phpstan-type Row array{node: string, type: string, id: string, url: ?string, y: int, problem: bool}
 * @phpstan-type Station array{id: string, open: bool, box: Box, rows: list<Row>, summary: list<array{type: string, count: int}>, problem: bool, toggle: string}
 * @phpstan-type Side array{node: string, kind: string, key: string, label: string, box: Box, url: ?string, problem: bool, folded: int}
 * @phpstan-type Item array{from: string, fromUrl: ?string, to: string, toUrl: ?string, kind: string, state: string, declared: bool, count: int, failed: int, lastAt: ?\DateTimeImmutable, label: ?string}
 * @phpstan-type Track array{id: string, path: string, state: string, moving: bool, count: int, label: array{x: int, y: int}, links: list<Item>, between: array{string, string}}
 * @phpstan-type Plan array{width: int, height: int, stations: list<Station>, sides: list<Side>, tracks: list<Track>, open: list<string>, all: bool, empty: bool, problems: list<Item>, links: int}
 *
 * @experimental like the Link contracts
 */
final readonly class YardPlan
{
    /** Small suites open unfolded: at most this many links. */
    public const int UNFOLD_UP_TO = 15;
    /** More partners than this on one side fold into "+ N partners". */
    public const int SIDE_MAX = 6;

    private const int WIDTH = 1120;
    private const int STATION_W = 170;
    private const int OPEN_W = 220;
    private const int STATION_H = 64;
    private const int ROW_H = 28;
    private const int SIDE_W = 170;
    private const int SIDE_GAP = 34;
    /** Column centres: inbound side, column 1, 2, 3, outbound side. */
    private const array COLUMNS = [85, 300, 560, 820, 1035];
    /** Where each product stands: column (1-3) and row (top, middle, bottom). */
    private const array PLACES = [
        'tollbooth' => [1, 'middle'],
        'fluxx' => [2, 'middle'],
        'signalbox' => [3, 'middle'],
        'headway' => [2, 'top'],
        'flagman' => [2, 'bottom'],
    ];
    private const array SPARE_PLACES = [[1, 'top'], [3, 'top'], [1, 'bottom'], [3, 'bottom']];

    /**
     * @param iterable<object> $resolvers ObjectReferenceResolverInterface, tagged switchyard.reference_resolver
     */
    public function __construct(
        private iterable $resolvers = [],
    ) {
    }

    /**
     * @param array<string, TrackedLink> $tracked
     * @param list<string>               $installed the products installed, in the suite's order
     * @param list<string>               $open      the stations unfolded on request
     * @param array<string, string>      $names     partner and system names, by "partner:key" or "system:key"
     * @param string|null                $partner   a partner's page: only its links, every station open
     *
     * @return Plan
     */
    public function build(array $tracked, array $installed, array $open = [], array $names = [], ?string $partner = null, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $links = array_values(array_filter($tracked, static function (TrackedLink $link) use ($installed, $partner): bool {
            foreach ([$link->link->from, $link->link->to] as $end) {
                $owner = $end->owner();
                if (null !== $owner && !\in_array($owner, $installed, true)) {
                    return false;
                }
            }

            return null === $partner || \in_array('partner:'.$partner, [(string) $link->link->from, (string) $link->link->to], true);
        }));

        $all = null !== $partner || \count($links) <= self::UNFOLD_UP_TO;
        // Every installed product is a station; on a partner's page, only those its links go through.
        $used = [];
        foreach ($links as $link) {
            $used[(string) $link->link->from->owner()] = true;
            $used[(string) $link->link->to->owner()] = true;
        }
        $stationIds = null === $partner ? $installed : array_values(array_filter($installed, static fn (string $id): bool => isset($used[$id])));
        $openIds = $all ? $stationIds : array_values(array_intersect($open, $stationIds));
        $urls = [];

        // The objects of each station, and whether each end is a partner or system on the inbound side.
        $objects = [];
        $inbound = [];
        $outbound = [];
        foreach ($links as $link) {
            foreach (['from' => $link->link->from, 'to' => $link->link->to] as $side => $end) {
                $owner = $end->owner();
                if (null !== $owner) {
                    if (LinkEndType::Object === $end->type) {
                        $objects[$owner][(string) $end] ??= $end;
                    }
                    continue;
                }
                'from' === $side ? $inbound[(string) $end] = $end : $outbound[(string) $end] = $end;
            }
        }
        // A partner or system that sends anything is drawn on the inbound side; one that only receives, outbound.
        $outbound = array_diff_key($outbound, $inbound);

        // Stations: boxes at their places, open ones with a row per object.
        $places = $this->places($stationIds);
        $heights = [];
        foreach ($stationIds as $id) {
            $rows = \in_array($id, $openIds, true) ? \count($objects[$id] ?? []) : 0;
            $heights[$id] = $rows > 0 ? 44 + $rows * self::ROW_H : self::STATION_H;
        }
        $rowHeight = static fn (string $row): int => max([self::STATION_H, ...array_map(static fn (string $id): int => $heights[$id], array_keys(array_filter($places, static fn (array $place): bool => $place[1] === $row)))]);
        $hasTop = [] !== array_filter($places, static fn (array $place): bool => 'top' === $place[1]);
        $hasBottom = [] !== array_filter($places, static fn (array $place): bool => 'bottom' === $place[1]);
        $rowY = ['top' => 16];
        $rowY['middle'] = $hasTop ? 16 + $rowHeight('top') + 64 : 40;
        $rowY['bottom'] = $rowY['middle'] + $rowHeight('middle') + 64;
        $height = ($hasBottom ? $rowY['bottom'] + $rowHeight('bottom') : $rowY['middle'] + $rowHeight('middle')) + 32;

        $nodes = [];
        $stations = [];
        foreach ($stationIds as $id) {
            [$column, $row] = $places[$id];
            $isOpen = \in_array($id, $openIds, true) && isset($objects[$id]);
            $w = $isOpen ? self::OPEN_W : self::STATION_W;
            $box = ['x' => self::COLUMNS[$column] - intdiv($w, 2), 'y' => $rowY[$row], 'w' => $w, 'h' => $heights[$id]];
            $nodes['product:'.$id] = $box;

            $rowsOut = [];
            $summary = [];
            $ends = $objects[$id] ?? [];
            uksort($ends, static fn (string $a, string $b): int => $a <=> $b);
            $i = 0;
            foreach ($ends as $name => $end) {
                $type = $end->reference->type ?? '?';
                $summary[$type] = ($summary[$type] ?? 0) + 1;
                if ($isOpen) {
                    $y = $box['y'] + 40 + $i * self::ROW_H;
                    $nodes[$name] = ['x' => $box['x'], 'y' => $y, 'w' => $w, 'h' => self::ROW_H];
                    $rowsOut[] = ['node' => $name, 'type' => $type, 'id' => $end->reference->id ?? $name, 'url' => $urls[$name] ??= $this->url($end), 'y' => $y, 'problem' => false];
                    ++$i;
                }
            }

            $toggle = $isOpen ? array_values(array_diff($openIds, [$id])) : [...$openIds, $id];
            $stations[] = [
                'id' => $id,
                'open' => $isOpen,
                'box' => $box,
                'rows' => $rowsOut,
                'summary' => array_map(static fn (string $type, int $count): array => ['type' => $type, 'count' => $count], array_keys($summary), $summary),
                'problem' => false,
                'toggle' => implode(',', $toggle),
            ];
        }

        // Partners and systems on both sides, centred on the middle row; past SIDE_MAX partners, the rest fold.
        // The host's systems never fold: there are few, and each is a station of its own.
        $sides = [];
        $folded = [];
        foreach ([0 => $inbound, 4 => $outbound] as $column => $ends) {
            uksort($ends, static fn (string $a, string $b): int => [str_starts_with($a, 'system:'), $a] <=> [str_starts_with($b, 'system:'), $b]);
            $partners = array_filter($ends, static fn (LinkEnd $end): bool => LinkEndType::Partner === $end->type);
            $rest = null === $partner && \count($partners) > self::SIDE_MAX ? \array_slice($partners, self::SIDE_MAX - 1, null, true) : [];
            $shown = array_diff_key($ends, $rest);
            $count = \count($shown) + ([] === $rest ? 0 : 1);
            $top = max(16, $rowY['middle'] + intdiv($rowHeight('middle'), 2) - intdiv(($count - 1) * self::SIDE_GAP, 2) - 10);
            $i = 0;
            foreach ($shown as $name => $end) {
                $box = ['x' => self::COLUMNS[$column] - intdiv(self::SIDE_W, 2), 'y' => $top + $i++ * self::SIDE_GAP, 'w' => self::SIDE_W, 'h' => 20];
                $nodes[$name] = $box;
                $sides[] = ['node' => $name, 'kind' => $end->type->value, 'key' => $end->key, 'label' => $names[$name] ?? $end->key, 'box' => $box, 'url' => null, 'problem' => false, 'folded' => 0];
            }
            if ([] !== $rest) {
                $node = 'more:'.$column;
                $box = ['x' => self::COLUMNS[$column] - intdiv(self::SIDE_W, 2), 'y' => $top + $i * self::SIDE_GAP, 'w' => self::SIDE_W, 'h' => 20];
                $nodes[$node] = $box;
                $sides[] = ['node' => $node, 'kind' => 'more', 'key' => '', 'label' => '', 'box' => $box, 'url' => null, 'problem' => false, 'folded' => \count($rest)];
                foreach (array_keys($rest) as $name) {
                    $folded[$name] = $node;
                }
            }
        }
        foreach ($sides as $side) {
            $height = max($height, $side['box']['y'] + 40);
        }

        // Tracks: one per pair of nodes, carrying its links.
        $nodeOf = static function (LinkEnd $end) use ($openIds, $nodes, $folded): string {
            $name = (string) $end;
            $owner = $end->owner();
            if (null === $owner) {
                return $folded[$name] ?? $name;
            }

            return \in_array($owner, $openIds, true) && isset($nodes[$name]) ? $name : 'product:'.$owner;
        };
        $grouped = [];
        $problems = [];
        foreach ($links as $tracked) {
            $a = $nodeOf($tracked->link->from);
            $b = $nodeOf($tracked->link->to);
            if ($a === $b) {
                continue;
            }
            $pair = strcmp($a, $b) < 0 ? $a.'>'.$b : $b.'>'.$a;
            $grouped[$pair]['between'] ??= [$a, $b];
            $grouped[$pair]['links'][] = $tracked;
            if ($tracked->state->problem()) {
                $problems[] = $this->item($tracked, $urls);
            }
        }

        $anchors = $this->anchors($grouped, $nodes);
        $tracks = [];
        $n = 0;
        foreach ($grouped as $pair => $group) {
            [$a, $b] = $group['between'];
            [$p1, $p2, $path] = self::path($nodes[$a], $nodes[$b], $anchors[$pair][$a] ?? 0, $anchors[$pair][$b] ?? 0);
            $states = array_map(static fn (TrackedLink $link): LinkState => $link->state, $group['links']);
            $state = LinkState::worst($states);
            $items = array_map(fn (TrackedLink $link): array => $this->item($link, $urls), $group['links']);
            usort($items, static fn (array $x, array $y): int => [$x['from'], $x['to']] <=> [$y['from'], $y['to']]);
            $tracks[] = [
                'id' => 'track-'.++$n,
                'path' => $path,
                'state' => $state->value,
                'moving' => [] !== array_filter($group['links'], static fn (TrackedLink $link): bool => $link->moving($now)),
                'count' => \count($group['links']),
                'label' => ['x' => intdiv($p1[0] + $p2[0], 2), 'y' => intdiv($p1[1] + $p2[1], 2)],
                'links' => $items,
                'between' => [$a, $b],
            ];
            if ($state->problem()) {
                foreach ($stations as &$station) {
                    if (\in_array('product:'.$station['id'], [$a, $b], true) || [] !== array_intersect([$a, $b], array_column($station['rows'], 'node'))) {
                        $station['problem'] = true;
                        foreach ($station['rows'] as &$row) {
                            if (\in_array($row['node'], [$a, $b], true)) {
                                $row['problem'] = true;
                            }
                        }
                        unset($row);
                    }
                }
                unset($station);
                foreach ($sides as &$side) {
                    $side['problem'] = $side['problem'] || \in_array($side['node'], [$a, $b], true);
                }
                unset($side);
            }
        }

        return [
            'width' => self::WIDTH,
            'height' => $height,
            'stations' => $stations,
            'sides' => $sides,
            'tracks' => $tracks,
            'open' => $openIds,
            'all' => $all,
            'empty' => [] === $links,
            'problems' => $problems,
            'links' => \count($links),
        ];
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, array{int, string}>
     */
    private function places(array $ids): array
    {
        $places = [];
        $spare = self::SPARE_PLACES;
        foreach ($ids as $id) {
            $places[$id] = self::PLACES[$id] ?? array_shift($spare) ?? [2, 'bottom'];
        }

        return $places;
    }

    /**
     * Where each track leaves each of its nodes, spread a few pixels apart when several leave the same side.
     *
     * @param array<string, array{between: array{string, string}, links: list<TrackedLink>}> $grouped
     * @param array<string, array{x: int, y: int, w: int, h: int}>                           $nodes
     *
     * @return array<string, array<string, int>> offset by pair, then node
     */
    private function anchors(array $grouped, array $nodes): array
    {
        $bySide = [];
        foreach ($grouped as $pair => $group) {
            [$a, $b] = $group['between'];
            foreach ([[$a, $b], [$b, $a]] as [$node, $other]) {
                $side = self::side($nodes[$node], $nodes[$other]);
                $toward = 'left' === $side || 'right' === $side ? $nodes[$other]['y'] : $nodes[$other]['x'];
                $bySide[$node.'|'.$side][] = [$pair, $toward];
            }
        }

        $offsets = [];
        foreach ($bySide as $key => $entries) {
            usort($entries, static fn (array $x, array $y): int => $x[1] <=> $y[1]);
            $node = explode('|', $key)[0];
            $count = \count($entries);
            foreach ($entries as $i => [$pair]) {
                $offsets[$pair][$node] = (int) round(($i - ($count - 1) / 2) * 7);
            }
        }

        return $offsets;
    }

    /**
     * @param array{x: int, y: int, w: int, h: int} $from
     * @param array{x: int, y: int, w: int, h: int} $to
     */
    private static function side(array $from, array $to): string
    {
        return match (true) {
            $from['x'] + $from['w'] <= $to['x'] => 'right',
            $to['x'] + $to['w'] <= $from['x'] => 'left',
            $from['y'] + $from['h'] <= $to['y'] => 'bottom',
            default => 'top',
        };
    }

    /**
     * Where a track touches a box: the middle of the side it leaves from, moved by $offset.
     *
     * @param array{x: int, y: int, w: int, h: int} $box
     *
     * @return array{int, int}
     */
    private static function point(array $box, string $side, int $offset): array
    {
        return match ($side) {
            'right' => [$box['x'] + $box['w'], $box['y'] + intdiv($box['h'], 2) + $offset],
            'left' => [$box['x'], $box['y'] + intdiv($box['h'], 2) + $offset],
            'bottom' => [$box['x'] + intdiv($box['w'], 2) + $offset, $box['y'] + $box['h']],
            default => [$box['x'] + intdiv($box['w'], 2) + $offset, $box['y']],
        };
    }

    /**
     * @param array{x: int, y: int, w: int, h: int} $a
     * @param array{x: int, y: int, w: int, h: int} $b
     *
     * @return array{array{int, int}, array{int, int}, string}
     */
    private static function path(array $a, array $b, int $offsetA, int $offsetB): array
    {
        $sideA = self::side($a, $b);
        $p1 = self::point($a, $sideA, $offsetA);
        $p2 = self::point($b, self::side($b, $a), $offsetB);

        if ('left' === $sideA || 'right' === $sideA) {
            $mid = intdiv($p1[0] + $p2[0], 2);
            $path = \sprintf('M%d %d C%d %d %d %d %d %d', $p1[0], $p1[1], $mid, $p1[1], $mid, $p2[1], $p2[0], $p2[1]);
        } else {
            $mid = intdiv($p1[1] + $p2[1], 2);
            $path = \sprintf('M%d %d C%d %d %d %d %d %d', $p1[0], $p1[1], $p1[0], $mid, $p2[0], $mid, $p2[0], $p2[1]);
        }

        return [$p1, $p2, $path];
    }

    /**
     * @param array<string, ?string> $urls
     *
     * @return Item
     */
    private function item(TrackedLink $tracked, array &$urls): array
    {
        $link = $tracked->link;

        return [
            'from' => (string) $link->from,
            'fromUrl' => $urls[(string) $link->from] ??= $this->url($link->from),
            'to' => (string) $link->to,
            'toUrl' => $urls[(string) $link->to] ??= $this->url($link->to),
            'kind' => $link->kind->value,
            'state' => $tracked->state->value,
            'declared' => $tracked->declared,
            'count' => $tracked->activity->count ?? 0,
            'failed' => $tracked->activity->failed ?? 0,
            'lastAt' => $tracked->activity?->lastAt,
            'label' => $link->label,
        ];
    }

    private function url(LinkEnd $end): ?string
    {
        if (null === $end->reference) {
            return null;
        }
        foreach ($this->resolvers as $resolver) {
            if (!$resolver instanceof ObjectReferenceResolverInterface) {
                continue;
            }
            try {
                $resolved = $resolver->resolve($end->reference);
            } catch (\Throwable) {
                continue;
            }
            if (null !== $resolved) {
                return $resolved->url;
            }
        }

        return null;
    }
}
