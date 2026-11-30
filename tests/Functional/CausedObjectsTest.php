<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Correlation\CausedObject;
use Switchyard\Kit\Correlation\CausedObjects;
use Switchyard\Kit\Tests\Fixtures\LinksKernel;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Twig\Environment;

/**
 * What an object started in the other products (sy_caused): asked of every product, each object once, resolved
 * to its page.
 */
final class CausedObjectsTest extends TestCase
{
    private ?LinksKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
    }

    public function testSeveralCausesGiveEachStartedObjectOnceWithItsPage(): void
    {
        $objects = $this->caused()->of(['alpha:run:42', 'alpha:step:42/push']);

        self::assertSame(
            [['beta:call:c2', '/beta/items/c2'], ['beta:call:c1', '/beta/items/c1'], ['beta:call:missing', null]],
            array_map(static fn (CausedObject $object): array => [(string) $object->reference, $object->url], $objects),
        );
        self::assertSame('beta:call:missing', $objects[2]->label, 'An object no resolver knows keeps its reference as label.');
    }

    public function testAProductThatFailsOrAWrongReferenceHidesNothingElse(): void
    {
        self::assertSame([], $this->caused()->of('alpha:run:boom'));
        self::assertSame([], $this->caused()->of('not a reference'));
        self::assertCount(2, $this->caused()->of(['alpha:run:boom', 'alpha:run:42']));
        self::assertCount(1, $this->caused()->of('alpha:run:42', limit: 1), 'The limit applies per product.');
    }

    public function testAnObjectsPageShowsWhatItStarted(): void
    {
        $twig = $this->container()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $block = $twig->createTemplate("{{ sy_caused(['alpha:run:42', 'alpha:step:42/push']) }}")->render();
        self::assertStringContainsString('Started', $block);
        self::assertStringContainsString('3 objects', $block);
        self::assertStringContainsString('href="/beta/items/c2"', $block);
        self::assertStringContainsString('beta:call:missing', $block);
        self::assertSame('', trim($twig->createTemplate("{{ sy_caused('alpha:run:7') }}")->render()), 'nothing when nothing was started');
    }

    private function caused(): CausedObjects
    {
        $caused = $this->container()->get(CausedObjects::class);
        self::assertInstanceOf(CausedObjects::class, $caused);

        return $caused;
    }

    private function container(): ContainerInterface
    {
        if (null === $this->kernel) {
            $this->kernel = new LinksKernel();
            $this->kernel->boot();
        }
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
