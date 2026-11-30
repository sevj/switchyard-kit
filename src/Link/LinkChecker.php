<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkEndType;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Partner\PartnerDirectory;
use Switchyard\Kit\Suite\SuiteProducts;

/**
 * What switchyard:links:check and AssertsLinks verify (links.md, section 4):
 *
 *  - every #[Link] attribute reads and has a start;
 *  - every end resolves: an object to its page, a system to switchyard.systems;
 *  - no client, file channel or source is a dead end (linked to nothing on its own side);
 *  - with $strict, no traffic in the window was undeclared.
 *
 * A partner the suite does not know and undeclared traffic without $strict are warnings.
 *
 * @experimental like the Link contracts
 */
final readonly class LinkChecker
{
    /**
     * The object types that must be reached from somewhere: nobody calls a client that nothing uses, a source
     * that no partner delivers to receives nothing.
     */
    private const array MUST_BE_REACHED = ['client', 'channel', 'source'];

    /**
     * @param iterable<object> $resolvers ObjectReferenceResolverInterface, tagged switchyard.reference_resolver
     */
    public function __construct(
        private LinkRegistry $registry,
        private iterable $resolvers = [],
        private ?SuiteProducts $products = null,
        private ?PartnerDirectory $partners = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return list<LinkProblem>
     */
    public function check(bool $strict = false, ?\DateTimeImmutable $since = null): array
    {
        $problems = [];
        foreach ($this->registry->attributeProblems() as $message) {
            $problems[] = new LinkProblem(LinkProblem::ATTRIBUTE, $message);
        }

        $declared = $this->registry->declared();
        $ends = [];
        $reached = [];
        foreach ($declared as $link) {
            $ends[(string) $link->from] = $link->from;
            $ends[(string) $link->to] = $link->to;
            $reached[(string) $link->to] = true;
        }

        $partnerKeys = null;
        foreach ($ends as $name => $end) {
            $problem = match ($end->type) {
                LinkEndType::Object => $this->resolves($end) ? null : new LinkProblem(LinkProblem::UNRESOLVED, \sprintf('"%s" does not resolve: renamed or removed without its declaration, or its product is not installed.', $name)),
                LinkEndType::System => isset($this->registry->systems()[$end->key]) ? null : new LinkProblem(LinkProblem::UNKNOWN_SYSTEM, \sprintf('"%s" is not declared under switchyard.systems.', $name)),
                LinkEndType::Partner => \in_array($end->key, $partnerKeys ??= $this->partnerKeys(), true) || null === $this->partners ? null : new LinkProblem(LinkProblem::UNKNOWN_PARTNER, \sprintf('The partner "%s" is not described under switchyard.partners.', $end->key), false),
                LinkEndType::Product => null !== $this->products && HealthReport::SUITE !== $end->key && !isset($this->products->all()[$end->key]) ? new LinkProblem(LinkProblem::UNRESOLVED, \sprintf('"%s": this product is not installed.', $name)) : null,
            };
            if (null !== $problem) {
                $problems[] = $problem;
            }

            $type = null === $end->reference ? null : $end->reference->type;
            if (\in_array($type, self::MUST_BE_REACHED, true) && !isset($reached[$name])) {
                $problems[] = new LinkProblem(LinkProblem::DEAD_END, \sprintf('"%s" is linked to nothing on its side: declare what %s it.', $name, 'source' === $type ? 'delivers to' : 'calls'));
            }
        }

        if (null !== $since) {
            foreach ($this->registry->tracked($since) as $tracked) {
                if (!$tracked->declared) {
                    $problems[] = new LinkProblem(LinkProblem::UNDECLARED, \sprintf('Seen but not declared: %s (%d since %s).', self::describe($tracked->link), $tracked->activity->count ?? 0, $since->format('Y-m-d H:i')), $strict);
                }
            }
        }

        return $problems;
    }

    public static function describe(Link $link): string
    {
        return \sprintf('%s %s %s', $link->from, $link->kind->value, $link->to);
    }

    private function resolves(LinkEnd $end): bool
    {
        if (null === $end->reference) {
            return false;
        }
        foreach ($this->resolvers as $resolver) {
            if (!$resolver instanceof ObjectReferenceResolverInterface) {
                continue;
            }
            try {
                if (null !== $resolver->resolve($end->reference)) {
                    return true;
                }
            } catch (\Throwable $exception) {
                $this->logger?->warning('{resolver} failed on {reference}: {message}', ['resolver' => $resolver::class, 'reference' => (string) $end, 'message' => $exception->getMessage()]);
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function partnerKeys(): array
    {
        try {
            return $this->partners?->keys() ?? [];
        } catch (\Throwable) {
            return [];
        }
    }
}
