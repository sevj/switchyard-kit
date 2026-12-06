<?php

declare(strict_types=1);

namespace Switchyard\Kit\Correlation;

use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Kit\Reference\ReferencePreload;

/**
 * Another product's object as a page shows it: its product (for the mark), its label without the product's
 * name in front (the mark already says it), its link and its state, from the products' resolvers.
 *
 * @internal
 */
final class ObjectLinks
{
    /** @var array<string, array{product: string, label: string, url: ?string, state: ?array{label: string, tone: string}}> */
    private array $resolved = [];

    /**
     * @param iterable<object> $resolvers services tagged switchyard.reference_resolver
     */
    public function __construct(private readonly iterable $resolvers = [])
    {
    }

    /**
     * Gives the products the references a page is about to show, so that each reads its own at once instead of one
     * query per reference. Only a hint: resolve() answers the same without it.
     *
     * @param iterable<ObjectReference|string|null> $references
     */
    public function preload(iterable $references): void
    {
        $pending = [];
        foreach ($references as $reference) {
            if (null !== $reference && '' !== (string) $reference && !isset($this->resolved[(string) $reference])) {
                $pending[] = $reference;
            }
        }
        ReferencePreload::into($this->resolvers, $pending);
    }

    /**
     * @return array{product: string, label: string, url: ?string, state: ?array{label: string, tone: string}}|null null for an empty reference
     */
    public function resolve(ObjectReference|string|null $reference): ?array
    {
        if (null === $reference || '' === (string) $reference) {
            return null;
        }
        $key = (string) $reference;
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }
        if (\is_string($reference)) {
            try {
                $reference = ObjectReference::fromString($reference);
            } catch (\InvalidArgumentException) {
                return $this->resolved[$key] = ['product' => '', 'label' => $key, 'url' => null, 'state' => null];
            }
        }

        foreach ($this->resolvers as $resolver) {
            if (!$resolver instanceof ObjectReferenceResolverInterface) {
                continue;
            }
            try {
                $found = $resolver->resolve($reference);
            } catch (\Throwable) {
                continue;
            }
            if (null !== $found) {
                // switchyard-contracts 1.6 gives a state; an older one has no such property.
                $state = isset($found->state) ? ['label' => $found->state->label, 'tone' => $found->state->tone->value] : null;

                return $this->resolved[$key] = ['product' => $reference->product, 'label' => self::label($reference, $found->label), 'url' => $found->url, 'state' => $state];
            }
        }

        return $this->resolved[$key] = ['product' => $reference->product, 'label' => $reference->type.' '.$reference->id, 'url' => null, 'state' => null];
    }

    /**
     * A resolver's label without the product's name (and the object's type) in front: "Tollbooth · GET /orders"
     * → "GET /orders", "fluxx workflow orders_import" → "orders_import". The label as given when nothing is left.
     */
    public static function label(ObjectReference $reference, string $label): string
    {
        $stripped = preg_replace('/^'.preg_quote($reference->product, '/').'\s*(·\s*)?('.preg_quote($reference->type, '/').'\s+)?/iu', '', $label) ?? $label;

        return '' === trim($stripped) ? $label : $stripped;
    }
}
