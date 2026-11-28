<?php

declare(strict_types=1);

namespace Switchyard\Kit\Product;

/**
 * A Switchyard product that appears in the shared back office. Services implementing it are tagged
 * `switchyard.product` automatically.
 */
interface ProductInterface
{
    /**
     * One lower-case word, also the prefix of the product's route names (`tollbooth` for `tollbooth_*`).
     */
    public function id(): string;

    public function name(): string;

    public function version(): string;

    /**
     * The route the brand and the launcher link to. It takes no parameters.
     */
    public function homeRoute(): string;

    /**
     * The small logo: inline SVG markup (starting with `<`), or the name of a Twig template that renders it.
     */
    public function mark(): string;

    /**
     * One line about the product's current state, for the launcher ("3 runs in progress"), already translated.
     */
    public function summary(): ?string;
}
