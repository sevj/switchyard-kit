<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkActivity;
use Switchyard\Contracts\Link\LinkActivityProviderInterface;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkKind;
use Switchyard\Contracts\Link\LinkProviderInterface;
use Switchyard\Kit\Reference\ReferencePreload;

/**
 * Every link of the application: what the products declare (configuration and building blocks), what the
 * host's code declares with #[Link], and what the products saw going through (links.md).
 *
 * @phpstan-type AttributeDeclaration array{to: string, kind: string, from: ?string, label: ?string}
 *
 * @experimental like the Link contracts
 */
final class LinkRegistry
{
    /** @var array<string, Link>|null */
    private ?array $declared = null;
    /** @var array<string, array<string, LinkActivity>> by the minute it starts from */
    private array $activity = [];
    /** @var list<string> */
    private array $attributeProblems = [];
    /** @var array<string, HostSystem> */
    private readonly array $systems;

    /**
     * @param iterable<LinkProviderInterface>                   $providers
     * @param iterable<LinkActivityProviderInterface>           $activityProviders
     * @param iterable<LinkOriginProviderInterface>             $originProviders
     * @param array<class-string, list<AttributeDeclaration>>   $attributes        collected by CollectLinkAttributesPass
     * @param array<string, array{name: ?string, kind: string}> $systems           switchyard.systems
     * @param iterable<LinkCauseResolverInterface>              $causeResolvers    turn a recorded cause (a run) into its declared end
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly iterable $activityProviders = [],
        private readonly iterable $originProviders = [],
        private readonly array $attributes = [],
        array $systems = [],
        private readonly ?LoggerInterface $logger = null,
        private readonly iterable $causeResolvers = [],
    ) {
        $hostSystems = [];
        foreach ($systems as $key => $system) {
            $hostSystems[$key] = new HostSystem($key, $system['name'] ?? $key, $system['kind']);
        }
        $this->systems = $hostSystems;
    }

    /**
     * Forgets what was gathered, so a long-running worker reads it again.
     */
    public function reset(): void
    {
        $this->declared = null;
        $this->activity = [];
        $this->attributeProblems = [];
    }

    /**
     * Where the #[Link] attributes of $class go, as written: what a class reaches by its own code.
     *
     * @return list<string>
     */
    public function attributeTargets(string $class): array
    {
        return array_map(static fn (array $declaration): string => $declaration['to'], $this->attributes[$class] ?? []);
    }

    /**
     * @return array<string, HostSystem>
     */
    public function systems(): array
    {
        return $this->systems;
    }

    /**
     * Every declared link once, by key: the first declaration wins.
     *
     * @return array<string, Link>
     */
    public function declared(): array
    {
        if (null !== $this->declared) {
            return $this->declared;
        }

        $declared = [];
        foreach ($this->providers as $provider) {
            try {
                foreach ($provider->links() as $link) {
                    $declared[$link->key()] ??= $link;
                }
            } catch (\Throwable $exception) {
                $this->logger?->error('{provider} could not list its links: {message}', ['provider' => $provider::class, 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        $this->attributeProblems = [];
        foreach ($this->fromAttributes() as $link) {
            $declared[$link->key()] ??= $link;
        }

        return $this->declared = $declared;
    }

    /**
     * What is wrong with the #[Link] attributes: an end that cannot be read, a class nothing runs.
     *
     * @return list<string>
     */
    public function attributeProblems(): array
    {
        $this->declared();

        return $this->attributeProblems;
    }

    /**
     * What went through the links since $since, by link key: added up within a product, and the widest of the
     * products' counts across them, since two products may watch the same traffic (Tollbooth its receptions, Fluxx
     * the runs they started) and it went through once.
     *
     * Kept for the request: the health checks, the alert signals, the general page and the links of an object all
     * read the last hour.
     *
     * @return array<string, LinkActivity>
     */
    public function activity(\DateTimeImmutable $since): array
    {
        $window = $since->format('Y-m-d H:i P');
        if (isset($this->activity[$window])) {
            return $this->activity[$window];
        }

        $reported = [];
        $ends = [];
        foreach ($this->activityProviders as $provider) {
            try {
                $activities = [];
                foreach ($provider->activity($since) as $activity) {
                    $activities[] = $activity;
                }
            } catch (\Throwable $exception) {
                $this->logger?->error('{provider} could not tell its link activity: {message}', ['provider' => $provider::class, 'message' => $exception->getMessage(), 'exception' => $exception]);

                continue;
            }
            $reported[] = $activities;
            foreach ($activities as $activity) {
                array_push($ends, $activity->link->from->reference, $activity->link->to->reference);
            }
        }
        // A cause per run: without this, a busy hour is a query per run.
        ReferencePreload::into($this->causeResolvers, $ends, $this->logger);

        $seen = [];
        $origins = [];
        foreach ($reported as $activities) {
            $own = [];
            foreach ($activities as $activity) {
                $activity = $this->onDeclaredEnds($activity, $origins);
                $key = $activity->link->key();
                $own[$key] = isset($own[$key]) ? self::add($own[$key], $activity) : $activity;
            }
            foreach ($own as $key => $activity) {
                $seen[$key] = isset($seen[$key]) ? self::widest($seen[$key], $activity) : $activity;
            }
        }

        return $this->activity[$window] = $seen;
    }

    /**
     * The declared links and the undeclared ones seen since $since, each with its state.
     *
     * @return array<string, TrackedLink> by link key
     */
    public function tracked(\DateTimeImmutable $since): array
    {
        $activity = $this->activity($since);
        $tracked = [];

        foreach ($this->declared() as $key => $link) {
            $tracked[$key] = TrackedLink::of($link, $activity[$key] ?? null);
        }
        foreach ($activity as $key => $seen) {
            $tracked[$key] ??= TrackedLink::of(null, $seen);
        }

        return $tracked;
    }

    /**
     * @return iterable<Link>
     */
    private function fromAttributes(): iterable
    {
        foreach ($this->attributes as $class => $declarations) {
            foreach ($declarations as $declaration) {
                try {
                    $to = LinkEnd::fromString($declaration['to']);
                    $kind = LinkKind::from($declaration['kind']);
                    $origins = null !== $declaration['from'] ? [LinkEnd::fromString($declaration['from'])] : $this->origins($class);
                } catch (\InvalidArgumentException|\ValueError $exception) {
                    $this->attributeProblems[] = \sprintf('#[Link] on %s: %s', $class, $exception->getMessage());
                    continue;
                }

                if ([] === $origins) {
                    $this->attributeProblems[] = \sprintf('#[Link] on %s: nothing runs this class (no workflow step, source handler or job), so the link has no start; give it a "from".', $class);
                    continue;
                }

                foreach ($origins as $from) {
                    if (!$from->equals($to)) {
                        yield new Link($from, $to, $kind, Link::HOST, $declaration['label']);
                    }
                }
            }
        }
    }

    /**
     * @param class-string $class
     *
     * @return list<LinkEnd>
     */
    private function origins(string $class): array
    {
        $origins = [];
        foreach ($this->originProviders as $provider) {
            try {
                foreach ($provider->origins($class) as $origin) {
                    $origins[(string) $origin] = $origin;
                }
            } catch (\Throwable $exception) {
                $this->logger?->error('{provider} could not tell what runs {class}: {message}', ['provider' => $provider::class, 'class' => $class, 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        return array_values($origins);
    }

    /**
     * The activity on the ends links are declared with: a run recorded as a cause counts for its workflow or job.
     *
     * @param array<string, LinkEnd> $origins the ends already looked up, by cause
     */
    private function onDeclaredEnds(LinkActivity $activity, array &$origins): LinkActivity
    {
        $link = $activity->link;
        $from = $this->origin($link->from, $origins);
        $to = $this->origin($link->to, $origins);
        if ($from === $link->from && $to === $link->to || $from->equals($to)) {
            return $activity;
        }

        return new LinkActivity(new Link($from, $to, $link->kind, $link->declaredBy, $link->label), $activity->count, $activity->failed, $activity->lastAt, $activity->lastFailedAt);
    }

    /**
     * @param array<string, LinkEnd> $origins
     */
    private function origin(LinkEnd $end, array &$origins): LinkEnd
    {
        if (null === $end->reference) {
            return $end;
        }
        $name = (string) $end;
        if (!isset($origins[$name])) {
            $origins[$name] = $end;
            foreach ($this->causeResolvers as $resolver) {
                try {
                    $origin = $resolver->origin($end->reference);
                } catch (\Throwable $exception) {
                    $this->logger?->warning('{resolver} could not resolve the cause {cause}: {message}', ['resolver' => $resolver::class, 'cause' => $name, 'message' => $exception->getMessage()]);
                    continue;
                }
                if (null !== $origin) {
                    $origins[$name] = $origin;
                    break;
                }
            }
        }

        return $origins[$name];
    }

    private static function add(LinkActivity $a, LinkActivity $b): LinkActivity
    {
        $latest = static fn (?\DateTimeImmutable $x, ?\DateTimeImmutable $y): ?\DateTimeImmutable => null === $x ? $y : (null === $y ? $x : max($x, $y));

        return new LinkActivity($a->link, $a->count + $b->count, $a->failed + $b->failed, $latest($a->lastAt, $b->lastAt), $latest($a->lastFailedAt, $b->lastFailedAt));
    }

    /**
     * Two products' views of the same traffic: the larger counts, the latest times.
     */
    private static function widest(LinkActivity $a, LinkActivity $b): LinkActivity
    {
        $latest = static fn (?\DateTimeImmutable $x, ?\DateTimeImmutable $y): ?\DateTimeImmutable => null === $x ? $y : (null === $y ? $x : max($x, $y));
        $count = max($a->count, $b->count);

        return new LinkActivity($a->link, $count, min($count, max($a->failed, $b->failed)), $latest($a->lastAt, $b->lastAt), $latest($a->lastFailedAt, $b->lastFailedAt));
    }
}
