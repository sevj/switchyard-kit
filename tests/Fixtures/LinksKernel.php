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
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\RouteCollection;

/**
 * A host with two products that declare links (AlphaLinks), a step class with #[Link] attributes and one
 * system of its own.
 */
final class LinksKernel extends Kernel
{
    use MicroKernelTrait {
        loadRoutes as private loadKernelRoutes;
    }
    use RestoresExceptionHandler;

    public function __construct(private readonly bool $withSystem = true, private readonly bool $easterEggs = true)
    {
        parent::__construct('links'.($withSystem ? '' : 'nosystem').($easterEggs ? '' : 'noeggs'), true);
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
        $container->extension('twig', ['paths' => [__DIR__.'/templates' => 'Fixtures']]);
        $container->extension('switchyard', [
            'partners' => ['acme' => ['name' => 'Acme Corp'], 'crm' => ['name' => 'The CRM']],
            'systems' => $this->withSystem ? ['legacy_erp' => ['name' => 'Legacy ERP', 'kind' => 'database']] : [],
            'easter_eggs' => $this->easterEggs,
        ]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set(PageController::class)->public();
        $services->set(AlphaProduct::class);
        $services->set(BetaProduct::class);
        $services->set(AlphaLinks::class)->tag('switchyard.reference_resolver');
        $services->set(BetaWatchesOrders::class);
        $services->set(PushStep::class);
        $services->set(BetaCausedObjects::class);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'switchyard');
        $routes->add('alpha_home', '/alpha')->controller(PageController::class);
        $routes->add('alpha_item', '/alpha/items/{id}')->controller(PageController::class);
        $routes->add('beta_home', '/beta')->controller(PageController::class);
    }

    public function loadRoutes(LoaderInterface $loader): RouteCollection
    {
        $routes = $this->loadKernelRoutes($loader);
        AssetRoutes::add($routes, '/sy');

        return $routes;
    }
}
