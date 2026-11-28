<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Kit\Product\ProductInterface;

final class AlphaProduct implements ProductInterface
{
    public function id(): string
    {
        return 'alpha';
    }

    public function name(): string
    {
        return 'Alpha';
    }

    public function version(): string
    {
        return '1.2.0';
    }

    public function homeRoute(): string
    {
        return 'alpha_home';
    }

    public function mark(): string
    {
        return '<svg class="alpha-mark" width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="2" width="20" height="20"></rect></svg>';
    }

    public function summary(): string
    {
        return '3 items waiting';
    }
}
