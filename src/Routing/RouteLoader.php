<?php

declare(strict_types=1);

namespace Switchyard\Kit\Routing;

use Switchyard\Kit\Controller\LoginController;
use Switchyard\Kit\Controller\UserPages;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The kit's own pages, imported by the host with `resource: . / type: switchyard`. Empty while the
 * suite's user management is off.
 *
 * @internal
 */
final class RouteLoader extends Loader
{
    public function __construct(
        private readonly bool $users,
        private readonly string $prefix = '/switchyard',
    ) {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();

        if (!$this->users) {
            return $routes;
        }

        $this->add($routes, 'switchyard_login', '/login', LoginController::class, ['GET', 'POST']);
        $this->add($routes, 'switchyard_logout', '/logout', LoginController::class);
        $this->add($routes, 'switchyard_users', '/users', UserPages::class.'::list');
        $this->add($routes, 'switchyard_user_new', '/users/new', UserPages::class.'::create', ['GET', 'POST']);
        $this->add($routes, 'switchyard_user', '/users/{id}', UserPages::class.'::edit', ['GET', 'POST'], ['id' => '\d+']);
        $this->add($routes, 'switchyard_user_toggle', '/users/{id}/toggle', UserPages::class.'::toggle', ['POST'], ['id' => '\d+']);
        $this->add($routes, 'switchyard_user_delete', '/users/{id}/delete', UserPages::class.'::delete', ['GET', 'POST'], ['id' => '\d+']);
        $this->add($routes, 'switchyard_account', '/account', UserPages::class.'::account', ['GET', 'POST']);

        return $routes;
    }

    /**
     * @param list<string>          $methods
     * @param array<string, string> $requirements
     */
    private function add(RouteCollection $routes, string $name, string $path, string $controller, array $methods = ['GET'], array $requirements = []): void
    {
        $routes->add($name, new Route($this->prefix.$path, ['_controller' => $controller], $requirements, methods: $methods));
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return 'switchyard' === $type;
    }
}
