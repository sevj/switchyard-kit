<?php

declare(strict_types=1);

namespace Switchyard\Kit\Reference;

use Psr\Log\LoggerInterface;
use Switchyard\Contracts\Reference\ObjectReference;

/**
 * Gives the references a page is about to resolve to the products that can read theirs at once.
 *
 * @internal between the packages of the suite
 */
final class ReferencePreload
{
    private function __construct()
    {
    }

    /**
     * @param iterable<object>                      $services   the resolvers about to be asked: those that are no ReferencePreloaderInterface are skipped
     * @param iterable<ObjectReference|string|null> $references as recorded: null and what is no reference are skipped
     */
    public static function into(iterable $services, iterable $references, ?LoggerInterface $logger = null): void
    {
        $parsed = [];
        foreach ($references as $reference) {
            if (null === $reference || '' === (string) $reference) {
                continue;
            }
            try {
                $parsed[(string) $reference] ??= $reference instanceof ObjectReference ? $reference : ObjectReference::fromString($reference);
            } catch (\InvalidArgumentException) {
                continue;
            }
        }
        // One reference is one query either way.
        if (\count($parsed) < 2) {
            return;
        }

        foreach ($services as $service) {
            if (!$service instanceof ReferencePreloaderInterface) {
                continue;
            }
            try {
                $service->preload(array_values($parsed));
            } catch (\Throwable $exception) {
                // Only a hint: the references are then resolved one by one.
                $logger?->warning('{service} could not preload references: {message}', ['service' => $service::class, 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }
    }
}
