<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Kit\Product\DevelopmentProductInterface;

final class BetaProduct implements DevelopmentProductInterface
{
    public function id(): string
    {
        return 'beta';
    }

    public function name(): string
    {
        return 'Beta';
    }

    public function version(): string
    {
        return '0.3.0';
    }

    public function homeRoute(): string
    {
        return 'beta_home';
    }

    public function mark(): string
    {
        return '@Fixtures/beta_mark.svg.twig';
    }

    public function tagline(): ?string
    {
        return null;
    }
}
