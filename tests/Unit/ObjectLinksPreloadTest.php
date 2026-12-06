<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Reference\ObjectReferenceResolverInterface;
use Switchyard\Contracts\Reference\ResolvedReference;
use Switchyard\Kit\Correlation\ObjectLinks;
use Switchyard\Kit\Reference\ReferencePreloaderInterface;

final class ObjectLinksPreloadTest extends TestCase
{
    public function testTheReferencesOfAListAreGivenOnceBeforeTheyAreResolved(): void
    {
        $resolver = new class implements ObjectReferenceResolverInterface, ReferencePreloaderInterface {
            /** @var list<list<string>> */
            public array $preloaded = [];

            public function preload(array $references): void
            {
                $this->preloaded[] = array_map(strval(...), $references);
            }

            public function resolve(ObjectReference $reference): ResolvedReference
            {
                return new ResolvedReference($reference, '/calls/'.$reference->id, 'GET /orders');
            }
        };
        $links = new ObjectLinks([$resolver]);

        $links->preload(['tollbooth:call:a', 'tollbooth:call:b', null, '', 'tollbooth:call:a', 'not a reference']);
        self::assertSame([['tollbooth:call:a', 'tollbooth:call:b']], $resolver->preloaded, 'Each reference once, the empty and malformed ones left out.');

        $links->resolve('tollbooth:call:a');
        $links->preload(['tollbooth:call:a', 'tollbooth:call:c']);
        self::assertCount(1, $resolver->preloaded, 'One reference left to read is one query either way: nothing to preload.');
    }
}
