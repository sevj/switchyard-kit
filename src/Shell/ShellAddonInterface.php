<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

/**
 * Markup a product adds at the end of every back office page, whichever product draws it: a widget such as
 * Telltale's help button. Tagged `switchyard.shell_addon` by autoconfiguration.
 */
interface ShellAddonInterface
{
    /**
     * Trusted HTML, printed as it is before the page's scripts; an empty string adds nothing to this page.
     */
    public function render(): string;
}
