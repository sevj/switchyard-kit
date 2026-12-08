<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Shell\Shell;
use Switchyard\Kit\Shell\ShellItem;
use Switchyard\Kit\Shell\ShellProduct;
use Switchyard\Kit\Shell\ShellSection;

final class ShellMenuTest extends TestCase
{
    public function testTheMenuCanBeFilteredOnceItHasMoreEntriesThanTheThresholdAtAnyDepth(): void
    {
        $short = $this->shell([new ShellSection('Top', null, $this->items(5), [new ShellSection('Inner', null, $this->items(Shell::FILTER_FROM - 5))])]);
        $long = $this->shell([new ShellSection('Top', null, $this->items(5), [new ShellSection('Inner', null, $this->items(Shell::FILTER_FROM - 4))])]);

        self::assertFalse($short->filterable());
        self::assertTrue($long->filterable());
    }

    /**
     * @return list<ShellItem>
     */
    private function items(int $count): array
    {
        return array_map(static fn (int $n): ShellItem => new ShellItem('Item '.$n, null, '/'.$n, null, false, null, null), range(1, $count));
    }

    /**
     * @param list<ShellSection> $sections
     */
    private function shell(array $sections): Shell
    {
        return new Shell(new ShellProduct('alpha', 'Alpha', '1.0', '<svg></svg>', null, '/alpha', true), [], 1, $sections, 'test', '8.0');
    }
}
