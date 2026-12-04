<?php

declare(strict_types=1);

namespace Switchyard\Kit\Correlation;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Correlation\CausedObjectsProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Kit\Reference\ReferencePreload;

/**
 * What the installed products started because of an object: the Signalbox calls a Fluxx step made, the Fluxx runs an
 * API call launched, the Flagman alerts about a run. Every product implementing switchyard-contracts'
 * CausedObjectsProviderInterface answers for its own objects, and each one is resolved to its page.
 *
 * Several causes can be asked at once (a run and each of its steps): what they started is gathered, each object once.
 * Objects of a product that read the same and come from the same cause are one line with their count, so a step that
 * made 36 identical calls does not fill the block with 36 identical lines.
 */
final readonly class CausedObjects
{
    public const int LIMIT = 20;

    /** How many objects are read per product and cause to count the identical ones. */
    public const int READ = 50;

    /**
     * @param iterable<object> $providers     CausedObjectsProviderInterface, tagged switchyard.caused_objects_provider
     * @param iterable<object> $resolvers     ObjectReferenceResolverInterface, tagged switchyard.reference_resolver
     * @param iterable<object> $listProviders CausedListProviderInterface, tagged switchyard.caused_list_provider
     */
    public function __construct(
        private iterable $providers = [],
        private iterable $resolvers = [],
        private ?LoggerInterface $logger = null,
        private iterable $listProviders = [],
    ) {
    }

    /**
     * @param string|ObjectReference|list<string|ObjectReference> $causes
     *
     * @return list<CausedObject> grouped by product, in the order the products answer, each product's most recent
     *                            first, at most $limit lines per product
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

        /** @var array<string, array{ObjectReference, ObjectReference}> $started the object and the cause it came from */
        $started = [];
        /** @var array<string, true> $capped "product|cause" pairs whose answer filled the read */
        $capped = [];
        foreach ($this->providers as $provider) {
            if (!$provider instanceof CausedObjectsProviderInterface) {
                continue;
            }
            foreach ($this->answers($provider, $references, max($limit, self::READ)) as [$cause, $answer]) {
                if (\count($answer) >= max($limit, self::READ)) {
                    $capped[$answer[0]->product.'|'.$cause] = true;
                }
                foreach ($answer as $reference) {
                    $started[(string) $reference] ??= [$reference, $cause];
                }
            }
        }

        ReferencePreload::into($this->resolvers, array_column($started, 0), $this->logger);

        /** @var array<string, array<string, array{object: CausedObject, cause: ObjectReference, count: int}>> $lines */
        $lines = [];
        foreach ($started as [$reference, $cause]) {
            $object = $this->resolve($reference);
            $key = $object->label.'|'.$cause;
            if (isset($lines[$reference->product][$key])) {
                ++$lines[$reference->product][$key]['count'];
            } else {
                $lines[$reference->product][$key] = ['object' => $object, 'cause' => $cause, 'count' => 1];
            }
        }

        $objects = [];
        foreach ($lines as $product => $byLabel) {
            foreach (\array_slice($byLabel, 0, $limit) as $line) {
                $object = $line['object'];
                $objects[] = 1 === $line['count'] ? $object : new CausedObject(
                    $object->reference,
                    $object->label,
                    $object->url,
                    $line['count'],
                    isset($capped[$product.'|'.$line['cause']]),
                    $this->listUrl($product, (string) $line['cause']),
                );
            }
        }

        return $objects;
    }

    /**
     * @param list<ObjectReference> $causes
     *
     * @return iterable<array{ObjectReference, list<ObjectReference>}> each cause with what the product started for it
     */
    private function answers(CausedObjectsProviderInterface $provider, array $causes, int $limit): iterable
    {
        if ($provider instanceof CausedObjectsBatchInterface && \count($causes) > 1) {
            try {
                $answers = $provider->causedByEach($causes, $limit);
            } catch (\Throwable $exception) {
                // One product failing must not hide what the others started.
                $this->logger?->error('Switchyard could not list what {cause} and others started: {message}', ['cause' => (string) $causes[0], 'message' => $exception->getMessage(), 'exception' => $exception]);

                return;
            }
            foreach ($causes as $cause) {
                yield [$cause, $answers[(string) $cause] ?? []];
            }

            return;
        }

        foreach ($causes as $cause) {
            try {
                $answer = $provider->causedBy($cause, $limit);
            } catch (\Throwable $exception) {
                $this->logger?->error('Switchyard could not list what {cause} started: {message}', ['cause' => (string) $cause, 'message' => $exception->getMessage(), 'exception' => $exception]);

                continue;
            }
            yield [$cause, $answer];
        }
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
                return new CausedObject($reference, ObjectLinks::label($reference, $resolved->label), $resolved->url);
            }
        }

        return new CausedObject($reference, (string) $reference, null);
    }

    private function listUrl(string $product, string $cause): ?string
    {
        foreach ($this->listProviders as $provider) {
            if ($provider instanceof CausedListProviderInterface && $provider->product() === $product) {
                return $provider->causedListUrl($cause);
            }
        }

        return null;
    }
}
