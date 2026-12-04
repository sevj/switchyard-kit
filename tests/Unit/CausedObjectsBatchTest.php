<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Correlation\CausedObjectsProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Kit\Correlation\CausedObject;
use Switchyard\Kit\Correlation\CausedObjects;
use Switchyard\Kit\Correlation\CausedObjectsBatchInterface;

final class CausedObjectsBatchTest extends TestCase
{
    public function testAProductThatAnswersForSeveralCausesIsAskedOnce(): void
    {
        $batch = new BatchCaused();
        $one = new OneByOneCaused();

        self::assertSame(
            self::references((new CausedObjects([$one]))->of(['alpha:run:1', 'alpha:step:1/a', 'alpha:step:1/b'])),
            self::references((new CausedObjects([$batch]))->of(['alpha:run:1', 'alpha:step:1/a', 'alpha:step:1/b'])),
        );
        self::assertSame([3, 0], [$one->asked, $batch->asked]);
        self::assertSame(1, $batch->askedForEach);
    }

    public function testASingleCauseIsAskedAsBefore(): void
    {
        $batch = new BatchCaused();

        self::assertCount(1, (new CausedObjects([$batch]))->of('alpha:run:1'));
        self::assertSame([1, 0], [$batch->asked, $batch->askedForEach]);
    }

    /**
     * @param list<CausedObject> $objects
     *
     * @return list<string>
     */
    private static function references(array $objects): array
    {
        return array_map(static fn (CausedObject $object): string => (string) $object->reference, $objects);
    }
}

class OneByOneCaused implements CausedObjectsProviderInterface
{
    public int $asked = 0;

    public function causedBy(ObjectReference $cause, int $limit = 20): array
    {
        ++$this->asked;

        return $this->started($cause);
    }

    /**
     * @return list<ObjectReference>
     */
    protected function started(ObjectReference $cause): array
    {
        return 'alpha:step:1/b' === (string) $cause ? [] : [new ObjectReference('beta', 'call', md5((string) $cause))];
    }
}

final class BatchCaused extends OneByOneCaused implements CausedObjectsBatchInterface
{
    public int $askedForEach = 0;

    public function causedByEach(array $causes, int $limit = 20): array
    {
        ++$this->askedForEach;
        $started = [];
        foreach ($causes as $cause) {
            if ([] !== $objects = $this->started($cause)) {
                $started[(string) $cause] = $objects;
            }
        }

        return $started;
    }
}
