<?php

declare(strict_types=1);

namespace Switchyard\Kit\Navigation;

/**
 * One entry of a product's side menu.
 */
final readonly class NavItem
{
    /**
     * @param string                                                 $label           a translation key in `$domain`, or the text itself when `$domain` is null
     * @param array<string, mixed>                                   $routeParameters
     * @param ?string                                                $icon            a name from the UI icon set, or inline SVG markup (starting with `<`)
     * @param bool|\Closure(string, array<string, mixed>): bool|null $active          null: active when the current route is `$route`; a closure gets the current route and its parameters
     */
    public function __construct(
        public string $label,
        public string $route,
        public array $routeParameters = [],
        public ?string $icon = null,
        public ?string $domain = null,
        public bool|\Closure|null $active = null,
        public ?int $counter = null,
        public ?Tone $counterTone = null,
        public bool $visible = true,
    ) {
    }

    /**
     * @param array<string, mixed> $currentParameters
     */
    public function isActive(?string $currentRoute, array $currentParameters): bool
    {
        if (\is_bool($this->active)) {
            return $this->active;
        }

        if (null === $currentRoute) {
            return false;
        }

        if ($this->active instanceof \Closure) {
            return (bool) ($this->active)($currentRoute, $currentParameters);
        }

        return $currentRoute === $this->route;
    }
}
