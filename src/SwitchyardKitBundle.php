<?php

declare(strict_types=1);

namespace Switchyard\Kit;

use Switchyard\Kit\Navigation\NavigationProviderInterface;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\Shell\ProductAccess;
use Switchyard\Kit\Shell\ShellBuilder;
use Switchyard\Kit\Twig\ShellExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

final class SwitchyardKitBundle extends AbstractBundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(ProductInterface::class)->addTag('switchyard.product');
        $builder->registerForAutoconfiguration(NavigationProviderInterface::class)->addTag('switchyard.navigation');

        $services = $container->services();

        $services->set('switchyard_kit.shell_builder', ShellBuilder::class)
            ->args([
                tagged_iterator('switchyard.product'),
                tagged_iterator('switchyard.navigation'),
                service('router'),
                service('request_stack'),
                param('kernel.environment'),
                service('security.token_storage')->nullOnInvalid(),
                service('switchyard_kit.product_access'),
            ]);

        $services->set('switchyard_kit.product_access', ProductAccess::class)
            ->args([
                service('request_stack'),
                service('security.access_map')->nullOnInvalid(),
                service('security.access.decision_manager')->nullOnInvalid(),
                service('security.token_storage')->nullOnInvalid(),
            ]);

        $services->set('switchyard_kit.twig.shell', ShellExtension::class)
            ->args([service('switchyard_kit.shell_builder')])
            ->tag('twig.extension');
    }
}
