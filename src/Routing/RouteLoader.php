<?php

declare(strict_types=1);

namespace Switchyard\Kit\Routing;

use Switchyard\Kit\Controller\LanguageController;
use Switchyard\Kit\Controller\LoginController;
use Switchyard\Kit\Controller\McpController;
use Switchyard\Kit\Controller\PartnerPages;
use Switchyard\Kit\Controller\SuitePages;
use Switchyard\Kit\Controller\UserPages;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The kit's own pages, imported by the host with `resource: . / type: switchyard`: the suite pages, and
 * the login and user pages when the suite manages its users.
 *
 * @internal
 */
final class RouteLoader extends Loader
{
    public function __construct(
        private readonly bool $users,
        private readonly string $prefix = '/switchyard',
        private readonly bool $mcp = false,
    ) {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();

        // The suite's pages: wherever the host imports the kit's routes.
        $this->add($routes, 'switchyard_home', '', SuitePages::class.'::home');
        $this->add($routes, 'switchyard_versions', '/versions', SuitePages::class.'::versions');
        $this->add($routes, 'switchyard_yard', '/yard', SuitePages::class.'::yard');
        $this->add($routes, 'switchyard_activity', '/activity', SuitePages::class.'::activity');
        // The suite's health is on the general page now: /health stays, as a permanent redirect there.
        $this->add($routes, 'switchyard_health', '/health', SuitePages::class.'::health');
        $this->add($routes, 'switchyard_health_json', '/health.json', SuitePages::class.'::healthJson');
        $this->add($routes, 'switchyard_search', '/search', SuitePages::class.'::search');
        $this->add($routes, 'switchyard_partners', '/partners', PartnerPages::class.'::list');
        $this->add($routes, 'switchyard_partner_new', '/partners/new', PartnerPages::class.'::create', ['GET', 'POST']);
        $this->add($routes, 'switchyard_partner', '/partners/{key}', PartnerPages::class.'::show', ['GET'], ['key' => '[a-z][a-z0-9_-]*']);
        $this->add($routes, 'switchyard_partner_edit', '/partners/{key}/edit', PartnerPages::class.'::edit', ['GET', 'POST'], ['key' => '[a-z][a-z0-9_-]*']);

        $this->add($routes, 'switchyard_language', '/language', LanguageController::class, ['POST']);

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

        if ($this->mcp) {
            // GET and DELETE answer 405 without a session; they stay routed so the client reads that from MCP itself.
            $this->add($routes, 'switchyard_mcp', '/mcp', McpController::class, ['GET', 'POST', 'DELETE', 'OPTIONS']);
        }

        return $routes;
    }

    /**
     * @param list<string>          $methods
     * @param array<string, string> $requirements
     */
    private function add(RouteCollection $routes, string $name, string $path, string $controller, array $methods = ['GET'], array $requirements = []): void
    {
        // The suite's own pages sit in its zone, with no subzone: the products declare theirs (docs/design/suite.md).
        $routes->add($name, new Route($this->prefix.$path, ['_controller' => $controller, '_zone' => 'Switchyard'], $requirements, methods: $methods));
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return 'switchyard' === $type;
    }
}
