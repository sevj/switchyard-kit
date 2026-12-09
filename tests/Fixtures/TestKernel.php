<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Kit\SwitchyardKitBundle;
use Switchyard\Ui\Asset\AssetRoutes;
use Switchyard\Ui\SwitchyardUiBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\RequestMatcher\PathRequestMatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Http\AccessMap;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;

/**
 * A host with the kit and one or two fake products.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait {
        loadRoutes as private loadKernelRoutes;
    }
    use RestoresExceptionHandler;

    /**
     * @param bool $secured with an access_control rule that keeps /beta for ROLE_BETA
     */
    public function __construct(private readonly int $productCount, private readonly bool $secured = false)
    {
        parent::__construct('test'.$productCount.($secured ? 'secured' : ''), true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new SwitchyardUiBundle();
        yield new SwitchyardKitBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/switchyard-kit-tests/'.$this->environment.'/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/switchyard-kit-tests/'.$this->environment.'/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            // The general page never asks GitHub for the latest versions in a test.
            'http_client' => ['enabled' => false],
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'translator' => ['default_path' => __DIR__.'/translations', 'fallbacks' => ['en']],
        ]);

        $container->extension('twig', [
            'paths' => [__DIR__.'/templates' => 'Fixtures'],
        ]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set(PageController::class)->public();
        $services->set(AlphaProduct::class);
        $services->set(AlphaNavigation::class);
        $services->set(AlphaAddon::class);
        $services->set('security.token_storage', TokenStorage::class)->public();

        if ($this->secured) {
            $services->set('security.access_map', AccessMap::class)
                ->call('add', [inline_service(PathRequestMatcher::class)->args(['^/beta']), ['ROLE_BETA']]);
            $services->set('security.access.decision_manager', AccessDecisionManager::class)
                ->args([[inline_service(RoleVoter::class)]]);
        }

        if ($this->productCount > 1) {
            $services->set(BetaProduct::class);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'switchyard');
        $routes->add('alpha_home', '/alpha')->controller(PageController::class);
        $routes->add('alpha_items', '/alpha/items')->controller(PageController::class);
        $routes->add('alpha_item', '/alpha/items/{id}')->controller(PageController::class);
        $routes->add('alpha_as_beta', '/alpha/as-beta')->controller(PageController::class)->defaults(['shellProduct' => 'beta']);
        $routes->add('beta_home', '/beta')->controller(PageController::class);
    }

    public function loadRoutes(LoaderInterface $loader): RouteCollection
    {
        $routes = $this->loadKernelRoutes($loader);
        AssetRoutes::add($routes, '/sy');

        return $routes;
    }
}
