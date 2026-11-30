<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Suite\OrderedProviders;

final class OrderedProvidersTest extends TestCase
{
    public function testTheSuitesProductsComeInTheWayTheWorkFlows(): void
    {
        $registered = array_map(self::provider(...), ['fluxx', 'tollbooth', 'headway', 'flagman', 'signalbox']);

        self::assertSame(['tollbooth', 'fluxx', 'signalbox', 'headway', 'flagman'], self::ids(new OrderedProviders($registered)));
    }

    public function testAProductTheOrderDoesNotNameComesAfterInItsRegistrationOrder(): void
    {
        $registered = array_map(self::provider(...), ['beta', 'flagman', 'switchyard', 'alpha', 'tollbooth']);

        self::assertSame(['tollbooth', 'flagman', 'beta', 'switchyard', 'alpha'], self::ids(new OrderedProviders($registered)));
    }

    public function testSeveralProvidersOfOneProductKeepTheirOrderAndTheOrderIsConfigurable(): void
    {
        $first = self::provider('fluxx');
        $second = self::provider('fluxx');
        $sorted = [...new OrderedProviders([$first, self::provider('tollbooth'), $second], ['fluxx', 'tollbooth'])];

        self::assertSame([$first, $second], \array_slice($sorted, 0, 2));
        self::assertSame('tollbooth', $sorted[2]->product());
    }

    public function testProductsAreReadByTheirId(): void
    {
        $products = [new class {
            public function id(): string
            {
                return 'flagman';
            }
        }, new class {
            public function id(): string
            {
                return 'tollbooth';
            }
        }];

        self::assertSame(['tollbooth', 'flagman'], array_map(static fn (object $product): string => $product->id(), [...new OrderedProviders($products, method: 'id')]));
    }

    private static function provider(string $product): OrderedProvidersTestProvider
    {
        return new OrderedProvidersTestProvider($product);
    }

    /**
     * @param iterable<OrderedProvidersTestProvider> $providers
     *
     * @return list<string>
     */
    private static function ids(iterable $providers): array
    {
        $ids = [];
        foreach ($providers as $provider) {
            $ids[] = $provider->product();
        }

        return $ids;
    }
}

/**
 * A provider of one product, as the suite's provider interfaces all are.
 */
final readonly class OrderedProvidersTestProvider
{
    public function __construct(private string $product)
    {
    }

    public function product(): string
    {
        return $this->product;
    }
}
