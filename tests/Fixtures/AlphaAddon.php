<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Kit\Shell\ShellAddonInterface;

final class AlphaAddon implements ShellAddonInterface
{
    public function render(): string
    {
        return '<div class="alpha-addon" data-addon></div>';
    }
}
