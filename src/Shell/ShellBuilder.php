<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

use Switchyard\Kit\Account\AccountSection;
use Switchyard\Kit\Account\AccountSectionProviderInterface;
use Switchyard\Kit\Attention\AttentionItem;
use Switchyard\Kit\Attention\AttentionProviderInterface;
use Switchyard\Kit\Navigation\NavigationProviderInterface;
use Switchyard\Kit\Navigation\NavItem;
use Switchyard\Kit\Navigation\NavSection;
use Switchyard\Kit\Product\DevelopmentProductInterface;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\SwitchyardKitBundle;
use Switchyard\Ui\Locale\LocalePreferenceInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Logout\LogoutUrlGenerator;

/**
 * Assembles the shell from the registered products and navigation providers.
 *
 * @internal
 */
final readonly class ShellBuilder
{
    /**
     * @param iterable<ProductInterface>                $products
     * @param iterable<NavigationProviderInterface>     $navigation
     * @param iterable<AttentionProviderInterface>      $attention
     * @param iterable<AccountSectionProviderInterface> $accountSections
     */
    public function __construct(
        private iterable $products,
        private iterable $navigation,
        private UrlGeneratorInterface $urls,
        private RequestStack $requests,
        private string $environment,
        private ?TokenStorageInterface $tokens = null,
        private ?ProductAccess $access = null,
        private ?LogoutUrlGenerator $logoutUrls = null,
        private iterable $attention = [],
        private iterable $accountSections = [],
        private ?LocalePreferenceInterface $language = null,
    ) {
    }

    public const string KIT = 'switchyard';
    public const string KIT_MARK = '<svg width="22" height="22" viewBox="0 0 16 16" fill="none" stroke-width="1.6" aria-hidden="true"><path d="M1 4h14M1 12h6c3 0 5-8 8-8" style="stroke: var(--sy-accent)"></path><path d="M1 12h14" style="stroke: var(--sy-edge)"></path></svg>';

    /**
     * The current firewall's logout path (a product's own, such as fluxx_logout), else the suite's.
     */
    private function logoutUrl(): ?string
    {
        try {
            $path = $this->logoutUrls?->getLogoutPath();
        } catch (\InvalidArgumentException) {
            $path = null;
        }

        return null !== $path && '' !== $path ? $path : $this->url('switchyard_logout');
    }

    /**
     * @param ?string $productId the current product; null picks it from the current route's name. The kit's
     *                           own pages pass `switchyard`: with several products they are the suite's
     *                           app, with one product they show inside it (suite.md 2.2)
     */
    public function build(?string $productId = null): Shell
    {
        $products = $this->indexProducts();

        if ([] === $products) {
            throw new \LogicException('No Switchyard product is registered: a product must implement '.ProductInterface::class.'.');
        }

        $request = $this->requests->getCurrentRequest();
        $route = $request?->attributes->get('_route');
        $route = \is_string($route) ? $route : null;
        $parameters = $request?->attributes->get('_route_params');
        /** @var array<string, mixed> $parameters */
        $parameters = \is_array($parameters) ? $parameters : [];

        $kit = self::KIT === $productId || (null === $productId && null !== $route && str_starts_with($route, self::KIT.'_'));
        $kitApp = $kit && \count($products) > 1;
        $current = $kitApp ? self::KIT : ($kit ? array_key_first($products) : $this->currentProduct($products, $productId, $route));
        $views = $this->productViews($products, $current);
        $sections = $this->sections($current, $route, $parameters);

        if ($kitApp) {
            $currentView = new ShellProduct(self::KIT, 'Switchyard', SwitchyardKitBundle::VERSION, self::KIT_MARK, null, $this->homeUrl(), true);
            $items = array_map(static fn (ShellProduct $view): ShellItem => new ShellItem($view->id, null, $view->href, $view->mark, false, null, null), $views);

            if ([] !== $items) {
                $sections[] = new ShellSection('shell.products', 'switchyard', $items);
            }
        } else {
            $currentView = array_values(array_filter($views, static fn (ShellProduct $view): bool => $view->current))[0];
        }

        $user = $this->tokens?->getToken()?->getUserIdentifier();

        return new Shell(
            $currentView,
            $views,
            \count($products),
            $sections,
            $this->environment,
            Kernel::VERSION,
            $user,
            null === $user ? null : $this->url('switchyard_account'),
            null === $user ? null : $this->logoutUrl(),
            \count($products) > 1 ? $this->url('switchyard_home') : null,
            \count($products) > 1 ? $this->url('switchyard_search') : null,
            null === $user ? [] : $this->attentionItems($views),
            null === $user ? [] : $this->accountSectionList($views),
            // Without security everyone may choose; with it, the page that keeps the choice needs a user.
            null === $user && null !== $this->tokens ? null : $this->url('switchyard_language'),
            null === $request ? null : $this->language?->preferredLocale($request),
        );
    }

    /**
     * @param list<ShellProduct> $views the products the user can open
     *
     * @return list<AttentionItem>
     */
    private function attentionItems(array $views): array
    {
        $open = array_map(static fn (ShellProduct $view): string => $view->id, $views);
        $items = [];

        foreach ($this->attention as $provider) {
            if (!\in_array($provider->product(), $open, true)) {
                continue;
            }

            foreach ($provider->attention() as $item) {
                if ($item->count > 0) {
                    $items[] = $item;
                }
            }
        }

        return $items;
    }

    /**
     * @param list<ShellProduct> $views the products the user can open
     *
     * @return list<AccountSection>
     */
    private function accountSectionList(array $views): array
    {
        $open = array_map(static fn (ShellProduct $view): string => $view->id, $views);
        $sections = [];

        foreach ($this->accountSections as $provider) {
            if (!\in_array($provider->product(), $open, true)) {
                continue;
            }

            foreach ($provider->sections() as $section) {
                $sections[] = $section;
            }
        }

        return $sections;
    }

    /**
     * Where to go when nothing else is asked: the overview with several products, else the first product
     * the user can open.
     */
    public function homeUrl(): string
    {
        $products = $this->indexProducts();

        // With several products, the suite's overview is where a user lands (suite.md 2.8).
        if (\count($products) > 1 && null !== $overview = $this->url('switchyard_home')) {
            return $overview;
        }

        foreach ($this->productViews($products, null) as $view) {
            return $view->href;
        }

        return $this->url('switchyard_account') ?? '/';
    }

    /**
     * The mark and name on the login page: Switchyard's with several products, else the product's. A product
     * rendering the login itself may add a `favicon` url to the brand; without one the page has Switchyard's.
     *
     * @return array{id: string, name: string, mark: string}
     */
    public function loginBrand(): array
    {
        $products = $this->indexProducts();

        if (1 === \count($products)) {
            $product = array_values($products)[0];

            return ['id' => $product->id(), 'name' => $product->name(), 'mark' => $product->mark()];
        }

        return ['id' => self::KIT, 'name' => 'Switchyard', 'mark' => self::KIT_MARK];
    }

    /**
     * The products the current user can open; the current one is always listed.
     *
     * @param array<string, ProductInterface> $products
     *
     * @return list<ShellProduct>
     */
    private function productViews(array $products, ?string $current): array
    {
        $views = [];

        foreach ($products as $id => $product) {
            $href = $this->urls->generate($product->homeRoute());

            if ($id !== $current && null !== $this->access && !$this->access->canOpen($href)) {
                continue;
            }

            $views[] = new ShellProduct($id, $product->name(), $product->version(), $product->mark(), $product->tagline(), $href, $id === $current, $product instanceof DevelopmentProductInterface);
        }

        return $views;
    }

    private function url(string $route): ?string
    {
        try {
            return $this->urls->generate($route);
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    /**
     * A product's mark (inline SVG or a template name), the suite's for "switchyard", null when unknown.
     */
    public function mark(string $productId): ?string
    {
        return self::KIT === $productId ? self::KIT_MARK : ($this->indexProducts()[$productId] ?? null)?->mark();
    }

    /**
     * A product's display name ("Signalbox"), "Switchyard" for the suite, null when unknown.
     */
    public function productName(string $productId): ?string
    {
        return self::KIT === $productId ? 'Switchyard' : ($this->indexProducts()[$productId] ?? null)?->name();
    }

    /**
     * @return array<string, ProductInterface>
     */
    private function indexProducts(): array
    {
        $products = [];

        foreach ($this->products as $product) {
            $id = $product->id();

            if (isset($products[$id])) {
                throw new \LogicException(\sprintf('Two Switchyard products use the id "%s".', $id));
            }

            $products[$id] = $product;
        }

        return $products;
    }

    /**
     * @param non-empty-array<string, ProductInterface> $products
     */
    private function currentProduct(array $products, ?string $productId, ?string $route): string
    {
        if (null !== $productId) {
            if (!isset($products[$productId])) {
                throw new \InvalidArgumentException(\sprintf('No Switchyard product has the id "%s". Registered: %s.', $productId, implode(', ', array_keys($products))));
            }

            return $productId;
        }

        $match = null;

        foreach (array_keys($products) as $id) {
            if (null !== $route && str_starts_with($route, $id.'_') && \strlen($id) > \strlen($match ?? '')) {
                $match = $id;
            }
        }

        return $match ?? array_key_first($products);
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<ShellSection>
     */
    private function sections(string $product, ?string $route, array $parameters): array
    {
        $sections = [];

        foreach ($this->navigation as $provider) {
            if ($provider->product() !== $product) {
                continue;
            }

            foreach ($provider->sections() as $section) {
                if (null !== $shellSection = $this->section($section, $route, $parameters, $product, false)) {
                    $sections[] = $shellSection;
                }
            }
        }

        return $sections;
    }

    /**
     * @param array<string, mixed> $parameters
     * @param string               $path       the labels of the sections it is in, joined, to name it in the browser's memory
     */
    private function section(NavSection $section, ?string $route, array $parameters, string $path, bool $nested): ?ShellSection
    {
        $items = array_values(array_map(
            fn (NavItem $item): ShellItem => new ShellItem(
                $item->label,
                $item->domain,
                $this->urls->generate($item->route, $item->routeParameters),
                $item->icon,
                $item->isActive($route, $parameters),
                $item->counter,
                $item->counterTone?->value,
            ),
            array_filter($section->items, static fn (NavItem $item): bool => $item->visible),
        ));

        // A section without a label cannot fold: there would be nothing left to click.
        $collapsible = ($nested || $section->collapsible) && null !== $section->label;
        $path .= '/'.($section->label ?? '');
        $sections = array_values(array_filter(array_map(
            fn (NavSection $inner): ?ShellSection => $this->section($inner, $route, $parameters, $path, true),
            $section->sections,
        )));

        if ([] === $items && [] === $sections) {
            return null;
        }

        $current = [] !== array_filter($items, static fn (ShellItem $item): bool => $item->active)
            || [] !== array_filter($sections, static fn (ShellSection $inner): bool => $inner->current);

        return new ShellSection($section->label, $section->domain, $items, $sections, $collapsible, $current, $collapsible ? $path : null);
    }
}
