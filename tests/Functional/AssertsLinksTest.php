<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use Switchyard\Kit\Test\AssertsLinks;
use Switchyard\Kit\Tests\Fixtures\LinksKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The trait a host uses in its own tests, on a host whose declarations are valid.
 */
final class AssertsLinksTest extends KernelTestCase
{
    use AssertsLinks;

    /**
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new LinksKernel();
    }

    public function testTheDeclarationsOfAValidHostPass(): void
    {
        self::bootKernel();

        self::assertLinksAreValid();
        self::assertLinksAreValid(false, new \DateTimeImmutable('-1 hour'));
    }

    public function testUndeclaredTrafficFailsWhenStrict(): void
    {
        self::bootKernel();

        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        self::assertLinksAreValid(true, new \DateTimeImmutable('-1 hour'));
    }
}
