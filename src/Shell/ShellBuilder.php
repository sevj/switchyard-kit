<?php

declare(strict_types=1);

namespace Switchyard\Kit\Shell;

use Switchyard\Kit\Navigation\NavigationProviderInterface;
use Switchyard\Kit\Navigation\NavItem;
use Switchyard\Kit\Product\ProductInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Assembles the shell from the registered products and navigation providers.
 *
 * @internal
 */
final readonly class ShellBuilder
{
    /**
     * @param iterable<ProductInterface>            $products
     * @param iterable<NavigationProviderInterface> $navigation
     */
    public function __construct(
        private iterable $products,
        private iterable $navigation,
        private UrlGeneratorInterface $urls,
        private RequestStack $requests,
        private string $environment,
        private ?TokenStorageInterface $tokens = null,
        private ?ProductAccess $access = null,
    ) {
    }

    /**
     * @param ?string $productId the current product; null picks it from the current route's name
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

        $current = $this->currentProduct($products, $productId, $route);

        $views = [];

        foreach ($products as $id => $product) {
            $href = $this->urls->generate($product->homeRoute());

            if ($id !== $current && null !== $this->access && !$this->access->canOpen($href)) {
                continue;
            }

            $views[] = new ShellProduct(
                $id,
                $product->name(),
                $product->version(),
                $product->mark(),
                $product->summary(),
                $href,
                $id === $current,
            );
        }

        $currentView = array_values(array_filter($views, static fn (ShellProduct $view): bool => $view->current))[0];

        return new Shell($currentView, $views, \count($products), $this->sections($current, $route, $parameters), $this->environment, Kernel::VERSION, $this->tokens?->getToken()?->getUserIdentifier());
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

                if ([] !== $items) {
                    $sections[] = new ShellSection($section->label, $section->domain, $items);
                }
            }
        }

        return $sections;
    }
}
