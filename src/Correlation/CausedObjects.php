<?php

declare(strict_types=1);

namespace Switchyard\Kit\Correlation;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Correlation\CausedObjectsProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;

/**
 * What the installed products started because of an object: the Signalbox calls a Fluxx step made, the Fluxx runs an
 * API call launched, the Flagman alerts about a run. Every product implementing switchyard-contracts'
 * CausedObjectsProviderInterface answers for its own objects, and each one is resolved to its page.
 *
 * Several causes can be asked at once (a run and each of its steps): what they started is gathered, each object once.
 */
final readonly class CausedObjects
{
    public const int LIMIT = 20;

    /**
     * @param iterable<object> $providers CausedObjectsProviderInterface, tagged switchyard.caused_objects_provider
     * @param iterable<object> $resolvers ObjectReferenceResolverInterface, tagged switchyard.reference_resolver
     */
    public function __construct(
        private iterable $providers = [],
        private iterable $resolvers = [],
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param string|ObjectReference|list<string|ObjectReference> $causes
     *
     * @return list<CausedObject> grouped by product, in the order the products answer, each product's most recent first
     */
    public function of(string|ObjectReference|array $causes, int $limit = self::LIMIT): array
    {
        $references = [];
        foreach (\is_array($causes) ? $causes : [$causes] as $cause) {
            try {
                $references[] = $cause instanceof ObjectReference ? $cause : ObjectReference::fromString($cause);
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        $started = [];
        foreach ($this->providers as $provider) {
            if (!$provider instanceof CausedObjectsProviderInterface) {
                continue;
            }
            foreach ($references as $cause) {
                try {
                    $answer = $provider->causedBy($cause, $limit);
                } catch (\Throwable $exception) {
                    // One product failing must not hide what the others started.
                    $this->logger?->error('Switchyard could not list what {cause} started: {message}', ['cause' => (string) $cause, 'message' => $exception->getMessage(), 'exception' => $exception]);

                    continue;
                }
                foreach ($answer as $reference) {
                    $started[(string) $reference] ??= $reference;
                }
            }
        }

        $byProduct = [];
        foreach ($started as $reference) {
            $byProduct[$reference->product][] = $reference;
        }

        $objects = [];
        foreach ($byProduct as $references) {
            foreach (\array_slice($references, 0, $limit) as $reference) {
                $objects[] = $this->resolve($reference);
            }
        }

        return $objects;
    }

    private function resolve(ObjectReference $reference): CausedObject
    {
        foreach ($this->resolvers as $resolver) {
            if (!$resolver instanceof ObjectReferenceResolverInterface) {
                continue;
            }
            try {
                $resolved = $resolver->resolve($reference);
            } catch (\Throwable $exception) {
                $this->logger?->error('Switchyard could not resolve {reference}: {message}', ['reference' => (string) $reference, 'message' => $exception->getMessage(), 'exception' => $exception]);

                continue;
            }
            if (null !== $resolved) {
                return new CausedObject($reference, $resolved->label, $resolved->url);
            }
        }

        return new CausedObject($reference, (string) $reference, null);
    }
}
