<?php

declare(strict_types=1);

namespace Switchyard\Kit\Test;

use Switchyard\Kit\Link\LinkChecker;
use Switchyard\Kit\Link\LinkProblem;

/**
 * For a host's tests, so CI runs the same checks as switchyard:links:check. Use it in a KernelTestCase:
 *
 *     use AssertsLinks;
 *
 *     public function testTheLinksAreDeclared(): void
 *     {
 *         self::bootKernel();
 *         self::assertLinksAreValid();
 *     }
 *
 * @experimental like the Link contracts
 */
trait AssertsLinks
{
    /**
     * Fails on the errors of switchyard:links:check. With $since, the traffic since then is checked too, and
     * undeclared traffic fails only when $strict.
     */
    public static function assertLinksAreValid(bool $strict = false, ?\DateTimeImmutable $since = null): void
    {
        $checker = static::getContainer()->get('switchyard_kit.link_checker');
        self::assertInstanceOf(LinkChecker::class, $checker, 'The suite\'s links need switchyard-contracts and switchyard-kit.');

        $errors = array_map(
            static fn (LinkProblem $problem): string => $problem->message,
            array_values(array_filter($checker->check($strict, $since), static fn (LinkProblem $problem): bool => $problem->error)),
        );

        self::assertSame([], $errors, "The links of the application are not valid:\n- ".implode("\n- ", $errors));
    }
}
