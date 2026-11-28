<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Stands in for sevj/switchyard-ui's Twig functions until the kit requires it.
 */
final class StubUiExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('sy_asset', static fn (string $package, string $file): string => '/assets/'.$package.'/'.$file),
            new TwigFunction('sy_icon', static fn (string $name, string $size = ''): string => \sprintf('<svg class="sy-icon%s" data-icon="%s"></svg>', '' === $size ? '' : ' '.$size, $name), ['is_safe' => ['html']]),
        ];
    }
}
