<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkEndType;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;

/**
 * Lays out the yard plan (links.md, section 6): the products as stations at fixed places that follow the
 * flow, the partners and the host's systems on the side of what they do (on the left for what they deliver,
 * on the right for what they receive: one that does both is drawn on both sides), one track per pair of
 * nodes, each with its links, its worst state and moving trains when traffic was seen lately.
 *
 * A station is folded (one box) or open (one row per object, each with its own tracks). Each track's label is
 * put on the first spot along its curve that covers no station, no partner and no other label. Positions
 * are computed here; the template only draws.
 *
 * @phpstan-type Box array{x: int, y: int, w: int, h: int}
 * @phpstan-type Row array{node: string, type: string, id: string, url: ?string, y: int, problem: bool}
 * @phpstan-type Station array{id: string, open: bool, box: Box, rows: list<Row>, summary: list<array{type: string, count: int}>, problem: bool, toggle: string}
 * @phpstan-type Side array{node: string, kind: string, key: string, label: string, box: Box, inbound: bool, problem: bool, folded: int}
 * @phpstan-type Name array{label: string, product: ?string, url: ?string}
 * @phpstan-type Item array{from: Name, to: Name, kind: string, state: string, declared: bool, count: int, failed: int, lastAt: ?\DateTimeImmutable, label: ?string}
 * @phpstan-type Track array{id: string, path: string, state: string, moving: bool, count: int, labelled: bool, label: array{x: int, y: int}, links: list<Item>, between: array{Name, Name}}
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
    private const int OPEN_W = 230;
    private const int STATION_H = 76;
    private const int ROW_H = 30;
    private const int ROW_GAP = 150;
    private const int SIDE_W = 170;
    private const int SIDE_H = 22;
    private const int SIDE_GAP = 52;
    private const int LABEL_H = 20;
    /** Column centres: inbound side, column 1, 2, 3, outbound side. */
    private const array COLUMNS = [85, 320, 560, 800, 1035];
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
        $resolved = [];

        // The objects of each station; partners and systems on the side of what they do.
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
                'from' === $side ? $inbound['in:'.$end] = $end : $outbound['out:'.$end] = $end;
            }
        }

        // Stations: boxes at their places, open ones with a row per object.
        $places = $this->places($stationIds);
        $heights = [];
        foreach ($stationIds as $id) {
            $rows = \in_array($id, $openIds, true) ? \count($objects[$id] ?? []) : 0;
            $heights[$id] = $rows > 0 ? 48 + $rows * self::ROW_H : self::STATION_H;
        }
        $rowHeight = static fn (string $row): int => max([self::STATION_H, ...array_map(static fn (string $id): int => $heights[$id], array_keys(array_filter($places, static fn (array $place): bool => $place[1] === $row)))]);
        $hasTop = [] !== array_filter($places, static fn (array $place): bool => 'top' === $place[1]);
        $hasBottom = [] !== array_filter($places, static fn (array $place): bool => 'bottom' === $place[1]);
        $rowY = ['top' => 24];
        $rowY['middle'] = $hasTop ? 24 + $rowHeight('top') + self::ROW_GAP : 56;
        $rowY['bottom'] = $rowY['middle'] + $rowHeight('middle') + self::ROW_GAP;
        $height = ($hasBottom ? $rowY['bottom'] + $rowHeight('bottom') : $rowY['middle'] + $rowHeight('middle')) + 48;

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
                    $y = $box['y'] + 44 + $i * self::ROW_H;
                    $nodes[$name] = ['x' => $box['x'], 'y' => $y, 'w' => $w, 'h' => self::ROW_H];
                    $rowsOut[] = ['node' => $name, 'type' => $type, 'id' => $end->reference->id ?? $name, 'url' => $this->resolved($end, $resolved)['url'], 'y' => $y, 'problem' => false];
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
            uksort($ends, static fn (string $a, string $b): int => [str_contains($a, ':system:'), $a] <=> [str_contains($b, ':system:'), $b]);
            $partners = array_filter($ends, static fn (LinkEnd $end): bool => LinkEndType::Partner === $end->type);
            $rest = null === $partner && \count($partners) > self::SIDE_MAX ? \array_slice($partners, self::SIDE_MAX - 1, null, true) : [];
            $shown = array_diff_key($ends, $rest);
            $count = \count($shown) + ([] === $rest ? 0 : 1);
            $top = max(24, $rowY['middle'] + intdiv($rowHeight('middle'), 2) - intdiv(($count - 1) * self::SIDE_GAP, 2) - intdiv(self::SIDE_H, 2));
            $i = 0;
            foreach ($shown as $node => $end) {
                $box = ['x' => self::COLUMNS[$column] - intdiv(self::SIDE_W, 2), 'y' => $top + $i++ * self::SIDE_GAP, 'w' => self::SIDE_W, 'h' => self::SIDE_H];
                $nodes[$node] = $box;
                $sides[] = ['node' => $node, 'kind' => $end->type->value, 'key' => $end->key, 'label' => $names[(string) $end] ?? $end->key, 'box' => $box, 'inbound' => 0 === $column, 'problem' => false, 'folded' => 0];
            }
            if ([] !== $rest) {
                $node = 'more:'.$column;
                $box = ['x' => self::COLUMNS[$column] - intdiv(self::SIDE_W, 2), 'y' => $top + $i * self::SIDE_GAP, 'w' => self::SIDE_W, 'h' => self::SIDE_H];
                $nodes[$node] = $box;
                $sides[] = ['node' => $node, 'kind' => 'more', 'key' => '', 'label' => '', 'box' => $box, 'inbound' => 0 === $column, 'problem' => false, 'folded' => \count($rest)];
                foreach (array_keys($rest) as $name) {
                    $folded[$name] = $node;
                }
            }
        }
        foreach ($sides as $side) {
            $height = max($height, $side['box']['y'] + 56);
        }

        // Tracks: one per pair of nodes, carrying its links.
        $nodeOf = static function (LinkEnd $end, bool $from) use ($openIds, $nodes, $folded): string {
            $name = (string) $end;
            $owner = $end->owner();
            if (null === $owner) {
                $node = ($from ? 'in:' : 'out:').$name;

                return $folded[$node] ?? $node;
            }

            return \in_array($owner, $openIds, true) && isset($nodes[$name]) ? $name : 'product:'.$owner;
        };
        $grouped = [];
        $problems = [];
        foreach ($links as $tracked) {
            $a = $nodeOf($tracked->link->from, true);
            $b = $nodeOf($tracked->link->to, false);
            if ($a === $b) {
                continue;
            }
            $pair = strcmp($a, $b) < 0 ? $a.'>'.$b : $b.'>'.$a;
            $grouped[$pair]['between'] ??= [$a, $b];
            $grouped[$pair]['links'][] = $tracked;
            if ($tracked->state->problem()) {
                $problems[] = $this->item($tracked, $names, $resolved);
            }
        }

        // Every box a label must not cover: the stations (with their rows) and the partners.
        $taken = array_values($nodes);
        $anchors = $this->anchors($grouped, $nodes);
        $tracks = [];
        $n = 0;
        foreach ($grouped as $pair => $group) {
            [$a, $b] = $group['between'];
            [$curve, $path] = self::curve($nodes[$a], $nodes[$b], $anchors[$pair][$a] ?? 0, $anchors[$pair][$b] ?? 0, array_column($stations, 'box'));
            $state = LinkState::worst(array_map(static fn (TrackedLink $link): LinkState => $link->state, $group['links']));
            $items = array_map(fn (TrackedLink $link): array => $this->item($link, $names, $resolved), $group['links']);
            usort($items, static fn (array $x, array $y): int => [$x['from']['label'], $x['to']['label']] <=> [$y['from']['label'], $y['to']['label']]);

            // A partner's or a system's single track carries no label: they would pile up on the side, and a problem
            // shows on the partner's name, in red.
            $side = 1 === preg_match('/^(in|out|more):/', $a) || 1 === preg_match('/^(in|out|more):/', $b);
            $labelled = !$side || \count($group['links']) > 1;
            $label = ['x' => (int) round(($curve[0][0] + $curve[3][0]) / 2), 'y' => (int) round(($curve[0][1] + $curve[3][1]) / 2)];
            if ($labelled) {
                $width = self::labelWidth(\count($group['links']), $state->problem());
                $label = self::freeSpot($curve, $width, $taken);
                $taken[] = ['x' => $label['x'] - intdiv($width, 2) - 4, 'y' => $label['y'] - intdiv(self::LABEL_H, 2) - 2, 'w' => $width + 8, 'h' => self::LABEL_H + 4];
            }

            $tracks[] = [
                'id' => 'track-'.++$n,
                'path' => $path,
                'state' => $state->value,
                'moving' => [] !== array_filter($group['links'], static fn (TrackedLink $link): bool => $link->moving($now)),
                'count' => \count($group['links']),
                'labelled' => $labelled,
                'label' => $label,
                'links' => $items,
                'between' => [$this->nodeName($a, $names, $resolved), $this->nodeName($b, $names, $resolved)],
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
                    if (\in_array($side['node'], [$a, $b], true)) {
                        $side['problem'] = true;
                    }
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
     * About how wide a track's label is: "3 links", a kind of link ("schedules"), and " · blocked" when it has a
     * problem, in the plan's 11 px monospace.
     */
    private static function labelWidth(int $count, bool $problem): int
    {
        return ($count > 1 ? 72 : 96) + ($problem ? 96 : 0);
    }

    /**
     * The first spot along the curve, from its middle outwards, where a label of $width covers no box in $taken.
     * Without one, the middle.
     *
     * @param array{array{float, float}, array{float, float}, array{float, float}, array{float, float}} $curve
     * @param list<array{x: int, y: int, w: int, h: int}>                                               $taken
     *
     * @return array{x: int, y: int}
     */
    private static function freeSpot(array $curve, int $width, array $taken): array
    {
        $candidates = [];
        foreach ([0.5, 0.4, 0.6, 0.3, 0.7, 0.2, 0.8, 0.15, 0.85] as $t) {
            $candidates[] = self::at($curve, $t);
        }
        // Then a little above or below the middle, for a curve that runs along a row of stations.
        $middle = self::at($curve, 0.5);
        foreach ([-26, 26, -48, 48, -72, 72, -100, 100] as $dy) {
            $candidates[] = [$middle[0], $middle[1] + $dy];
        }

        foreach ($candidates as [$x, $y]) {
            $box = ['x' => (int) round($x) - intdiv($width, 2), 'y' => (int) round($y) - intdiv(self::LABEL_H, 2), 'w' => $width, 'h' => self::LABEL_H];
            $free = true;
            foreach ($taken as $other) {
                if ($box['x'] < $other['x'] + $other['w'] && $other['x'] < $box['x'] + $box['w'] && $box['y'] < $other['y'] + $other['h'] && $other['y'] < $box['y'] + $box['h']) {
                    $free = false;
                    break;
                }
            }
            if ($free) {
                return ['x' => (int) round($x), 'y' => (int) round($y)];
            }
        }

        return ['x' => (int) round($middle[0]), 'y' => (int) round($middle[1])];
    }

    /**
     * @param array{array{float, float}, array{float, float}, array{float, float}, array{float, float}} $c
     *
     * @return array{float, float}
     */
    private static function at(array $c, float $t): array
    {
        $u = 1 - $t;

        return [
            $u ** 3 * $c[0][0] + 3 * $u ** 2 * $t * $c[1][0] + 3 * $u * $t ** 2 * $c[2][0] + $t ** 3 * $c[3][0],
            $u ** 3 * $c[0][1] + 3 * $u ** 2 * $t * $c[1][1] + 3 * $u * $t ** 2 * $c[2][1] + $t ** 3 * $c[3][1],
        ];
    }

    /**
     * @param array{x: int, y: int, w: int, h: int} $box
     * @param array{float|int, float|int}           $point
     */
    private static function inside(array $box, array $point): bool
    {
        return $point[0] > $box['x'] && $point[0] < $box['x'] + $box['w'] && $point[1] > $box['y'] && $point[1] < $box['y'] + $box['h'];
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
                $offsets[$pair][$node] = (int) round(($i - ($count - 1) / 2) * 9);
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
     * The track's cubic curve between two boxes, and its SVG path.
     *
     * A track that would run through a station on its way goes around it, above or below, whichever is closer.
     *
     * @param array{x: int, y: int, w: int, h: int}       $a
     * @param array{x: int, y: int, w: int, h: int}       $b
     * @param list<array{x: int, y: int, w: int, h: int}> $stations
     *
     * @return array{array{array{float, float}, array{float, float}, array{float, float}, array{float, float}}, string}
     */
    private static function curve(array $a, array $b, int $offsetA, int $offsetB, array $stations = []): array
    {
        $sideA = self::side($a, $b);
        $p1 = self::point($a, $sideA, $offsetA);
        $p2 = self::point($b, self::side($b, $a), $offsetB);

        if ('left' === $sideA || 'right' === $sideA) {
            $mid = intdiv($p1[0] + $p2[0], 2);
            $c1 = [$mid, $p1[1]];
            $c2 = [$mid, $p2[1]];
        } else {
            $mid = intdiv($p1[1] + $p2[1], 2);
            $c1 = [$p1[0], $mid];
            $c2 = [$p2[0], $mid];
        }

        $curve = [[(float) $p1[0], (float) $p1[1]], [(float) $c1[0], (float) $c1[1]], [(float) $c2[0], (float) $c2[1]], [(float) $p2[0], (float) $p2[1]]];
        $obstacles = array_values(array_filter($stations, static function (array $box) use ($curve, $a, $b): bool {
            if ($box === $a || $box === $b || self::inside($box, [$a['x'] + 1, $a['y'] + 1]) || self::inside($box, [$b['x'] + 1, $b['y'] + 1])) {
                return false;
            }
            foreach ([0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8] as $t) {
                if (self::inside($box, self::at($curve, $t))) {
                    return true;
                }
            }

            return false;
        }));
        if ([] !== $obstacles && ('left' === $sideA || 'right' === $sideA)) {
            $top = min(array_map(static fn (array $box): int => $box['y'], $obstacles));
            $bottom = max(array_map(static fn (array $box): int => $box['y'] + $box['h'], $obstacles));
            $level = ($p1[1] + $p2[1]) / 2;
            // The curve's middle is (p1 + 3 c1 + 3 c2 + p2) / 8: aim it 28 px clear of the stations in the way.
            $target = $level - $top < $bottom - $level ? $top - 28 : $bottom + 28;
            $cy = (int) round(($target - ($p1[1] + $p2[1]) / 8) / 0.75);
            $dx = intdiv($p2[0] - $p1[0], 4);
            $c1 = [$p1[0] + $dx, $cy];
            $c2 = [$p2[0] - $dx, $cy];
        }

        return [
            [[(float) $p1[0], (float) $p1[1]], [(float) $c1[0], (float) $c1[1]], [(float) $c2[0], (float) $c2[1]], [(float) $p2[0], (float) $p2[1]]],
            \sprintf('M%d %d C%d %d %d %d %d %d', $p1[0], $p1[1], $c1[0], $c1[1], $c2[0], $c2[1], $p2[0], $p2[1]),
        ];
    }

    /**
     * @param array<string, string>                              $names
     * @param array<string, array{label: ?string, url: ?string}> $resolved
     *
     * @return Item
     */
    private function item(TrackedLink $tracked, array $names, array &$resolved): array
    {
        $link = $tracked->link;

        return [
            'from' => $this->name($link->from, $names, $resolved),
            'to' => $this->name($link->to, $names, $resolved),
            'kind' => $link->kind->value,
            'state' => $tracked->state->value,
            'declared' => $tracked->declared,
            'count' => $tracked->activity->count ?? 0,
            'failed' => $tracked->activity->failed ?? 0,
            'lastAt' => $tracked->activity?->lastAt,
            'label' => $link->label,
        ];
    }

    /**
     * How a node of the plan is named: a station by its product, a row by its object, a partner or a system by
     * its name, the folded partners by their count.
     *
     * @param array<string, string>                              $names
     * @param array<string, array{label: ?string, url: ?string}> $resolved
     *
     * @return Name
     */
    private function nodeName(string $node, array $names, array &$resolved): array
    {
        if (str_starts_with($node, 'more:')) {
            return ['label' => '…', 'product' => null, 'url' => null];
        }
        $end = preg_replace('/^(in|out):/', '', $node) ?? $node;

        return $this->name(LinkEnd::fromString($end), $names, $resolved);
    }

    /**
     * @param array<string, string>                              $names
     * @param array<string, array{label: ?string, url: ?string}> $resolved
     *
     * @return Name
     */
    private function name(LinkEnd $end, array $names, array &$resolved): array
    {
        return match ($end->type) {
            LinkEndType::Product => ['label' => $end->key, 'product' => $end->key, 'url' => null],
            LinkEndType::Partner, LinkEndType::System => ['label' => $names[(string) $end] ?? $end->key, 'product' => null, 'url' => null],
            LinkEndType::Object => ['label' => $this->resolved($end, $resolved)['label'] ?? ($end->reference->type ?? '').' '.($end->reference->id ?? ''), 'product' => $end->owner(), 'url' => $this->resolved($end, $resolved)['url']],
        };
    }

    /**
     * An object's page and label from the products' resolvers, without the product's name in front: the
     * product's mark is drawn next to it.
     *
     * @param array<string, array{label: ?string, url: ?string}> $resolved
     *
     * @return array{label: ?string, url: ?string}
     */
    private function resolved(LinkEnd $end, array &$resolved): array
    {
        $key = (string) $end;
        if (isset($resolved[$key])) {
            return $resolved[$key];
        }
        $resolved[$key] = ['label' => null, 'url' => null];
        if (null === $end->reference) {
            return $resolved[$key];
        }
        foreach ($this->resolvers as $resolver) {
            if (!$resolver instanceof ObjectReferenceResolverInterface) {
                continue;
            }
            try {
                $found = $resolver->resolve($end->reference);
            } catch (\Throwable) {
                continue;
            }
            if (null !== $found) {
                $label = preg_replace('/^'.preg_quote($end->reference->product, '/').'\s*(·\s*)?/iu', '', $found->label) ?? $found->label;

                return $resolved[$key] = ['label' => '' === trim($label) ? $found->label : $label, 'url' => $found->url];
            }
        }

        return $resolved[$key];
    }
}
