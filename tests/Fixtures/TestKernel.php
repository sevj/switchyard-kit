<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Kit\SwitchyardKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

/**
 * A host with the kit and one or two fake products.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(private readonly int $productCount)
    {
        parent::__construct('test'.$productCount, true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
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
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'translator' => ['default_path' => __DIR__.'/translations', 'fallbacks' => ['en']],
        ]);

        $container->extension('twig', [
            'paths' => [__DIR__.'/templates' => 'Fixtures', __DIR__.'/ui' => 'SwitchyardUi'],
        ]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set(StubUiExtension::class);
        $services->set(PageController::class)->public();
        $services->set(AlphaProduct::class);
        $services->set(AlphaNavigation::class);
        $services->set('security.token_storage', TokenStorage::class)->public();

        if ($this->productCount > 1) {
            $services->set(BetaProduct::class);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('alpha_home', '/alpha')->controller(PageController::class);
        $routes->add('alpha_items', '/alpha/items')->controller(PageController::class);
        $routes->add('alpha_item', '/alpha/items/{id}')->controller(PageController::class);
        $routes->add('alpha_as_beta', '/alpha/as-beta')->controller(PageController::class)->defaults(['shellProduct' => 'beta']);
        $routes->add('beta_home', '/beta')->controller(PageController::class);
    }
}
