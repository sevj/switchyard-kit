<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Signal\AlertRuleLinkInterface;
use Switchyard\Kit\Shell\ShellBuilder;
use Switchyard\Kit\Twig\ShellExtension;

final class AlertRuleUrlTest extends TestCase
{
    public function testWithoutAnAlertingProductThereIsNoLink(): void
    {
        self::assertNull(new ShellExtension($this->builder())->alertRuleUrl('fluxx.run.failed', ['workflow' => 'catalog_sync']));
    }

    public function testTheAlertingProductGivesTheLinkWithTheAttributesAsText(): void
    {
        $links = new class implements AlertRuleLinkInterface {
            /** @var array<string, string> */
            public array $attributes = [];

            public function newRuleUrl(string $alertType, array $attributes = []): ?string
            {
                $this->attributes = $attributes;

                return 'fluxx.run.failed' === $alertType ? '/switchyard/flagman/rules/new?type='.$alertType : null;
            }
        };
        $extension = new ShellExtension($this->builder(), $links);

        self::assertSame('/switchyard/flagman/rules/new?type=fluxx.run.failed', $extension->alertRuleUrl('fluxx.run.failed', ['workflow' => 'catalog_sync', 'attempt' => 3, 'final' => true]));
        self::assertSame(['workflow' => 'catalog_sync', 'attempt' => '3', 'final' => 'true'], $links->attributes);
        self::assertNull($extension->alertRuleUrl('unknown.type'));
    }

    private function builder(): ShellBuilder
    {
        return new \ReflectionClass(ShellBuilder::class)->newInstanceWithoutConstructor();
    }
}
