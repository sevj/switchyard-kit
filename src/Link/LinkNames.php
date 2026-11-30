<?php

declare(strict_types=1);

namespace Switchyard\Kit\Link;

use Switchyard\Contracts\Link\LinkEnd;
use Switchyard\Contracts\Link\LinkEndType;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;

/**
 * How the suite names the end of a link for people: a product by its id (drawn with its mark), an object by the
 * label its product's resolver gives, without the product's name in front, a partner or a system by its name.
 *
 * @phpstan-type Name array{label: string, product: ?string, url: ?string, type: ?string}
 *
 * @experimental like the Link contracts
 */
final class LinkNames
{
    /** @var array<string, array{label: ?string, url: ?string}> */
    private array $resolved = [];

    /**
     * @param iterable<object> $resolvers ObjectReferenceResolverInterface, tagged switchyard.reference_resolver
     */
    public function __construct(
        private readonly iterable $resolvers = [],
    ) {
    }

    /**
     * @param array<string, string> $names partner and system names, by "partner:key" or "system:key"
     *
     * @return Name
     */
    public function name(LinkEnd $end, array $names = []): array
    {
        return match ($end->type) {
            LinkEndType::Product => ['label' => $end->key, 'product' => $end->key, 'url' => null, 'type' => null],
            LinkEndType::Partner, LinkEndType::System => ['label' => $names[(string) $end] ?? $end->key, 'product' => null, 'url' => null, 'type' => $end->type->value],
            LinkEndType::Object => [
                'label' => $this->resolved($end)['label'] ?? ($end->reference->type ?? '').' '.($end->reference->id ?? ''),
                'product' => $end->owner(),
                'url' => $this->resolved($end)['url'],
                'type' => $end->reference?->type,
            ],
        };
    }

    /**
     * @return array{label: ?string, url: ?string}
     */
    public function resolved(LinkEnd $end): array
    {
        $key = (string) $end;
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }
        $this->resolved[$key] = ['label' => null, 'url' => null];
        if (null === $end->reference) {
            return $this->resolved[$key];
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
                // "fluxx workflow orders_import" → "orders_import": the mark and the type are drawn next to it.
                $label = preg_replace('/^'.preg_quote($end->reference->product, '/').'\s*(·\s*)?('.preg_quote($end->reference->type, '/').'\s+)?/iu', '', $found->label) ?? $found->label;

                return $this->resolved[$key] = ['label' => '' === trim($label) ? $found->label : $label, 'url' => $found->url];
            }
        }

        return $this->resolved[$key];
    }
}
