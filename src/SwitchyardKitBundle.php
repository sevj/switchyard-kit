<?php

declare(strict_types=1);

namespace Switchyard\Kit;

use Switchyard\Kit\Activity\ActivityProviderInterface;
use Switchyard\Kit\Command\CreateUserCommand;
use Switchyard\Kit\Command\SetupUsersCommand;
use Switchyard\Kit\Controller\LoginController;
use Switchyard\Kit\Controller\UserPages;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Navigation\KitNavigation;
use Switchyard\Kit\Navigation\NavigationProviderInterface;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\Routing\RouteLoader;
use Switchyard\Kit\Search\SearchProviderInterface;
use Switchyard\Kit\Shell\ProductAccess;
use Switchyard\Kit\Shell\ShellBuilder;
use Switchyard\Kit\Summary\ProductSummaryProviderInterface;
use Switchyard\Kit\Twig\ShellExtension;
use Switchyard\Kit\User\LoginListener;
use Switchyard\Kit\User\SessionLocalePreference;
use Switchyard\Kit\User\User;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserProvider;
use Switchyard\Kit\User\UserStore;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

final class SwitchyardKitBundle extends AbstractBundle
{
    public const string VERSION = '0.2.0-dev';

    protected string $extensionAlias = 'switchyard';

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('security')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultFalse()
                            ->info('The suite\'s own users: one login and one user screen for every product. Needs SecurityBundle and Doctrine DBAL.')
                        ->end()
                        ->scalarNode('connection')
                            ->defaultValue('default')
                            ->info('The DBAL connection holding the user table: a DoctrineBundle connection name, or a service id.')
                        ->end()
                        ->scalarNode('table')->defaultValue('switchyard_user')->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!self::usersEnabled($builder)) {
            return;
        }

        // The kit's own pages (login, users, My account) get the suite's language like the products'.
        if ($builder->hasExtension('switchyard_ui')) {
            $builder->prependExtensionConfig('switchyard_ui', ['route_prefixes' => ['switchyard_']]);
        }

        if (!$builder->hasExtension('security')) {
            return;
        }

        $builder->prependExtensionConfig('security', [
            'password_hashers' => [User::class => 'auto'],
            'providers' => ['switchyard_users' => ['id' => 'switchyard_kit.user_provider']],
        ]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(ProductInterface::class)->addTag('switchyard.product');
        $builder->registerForAutoconfiguration(NavigationProviderInterface::class)->addTag('switchyard.navigation');
        $builder->registerForAutoconfiguration(HealthCheckProviderInterface::class)->addTag('switchyard.health');
        $builder->registerForAutoconfiguration(ProductSummaryProviderInterface::class)->addTag('switchyard.summary');
        $builder->registerForAutoconfiguration(ActivityProviderInterface::class)->addTag('switchyard.activity');
        $builder->registerForAutoconfiguration(SearchProviderInterface::class)->addTag('switchyard.search');

        /** @var array{enabled: bool, connection: string, table: string} $security */
        $security = $config['security'];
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
        $services->alias(ShellBuilder::class, 'switchyard_kit.shell_builder');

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

        $services->set('switchyard_kit.route_loader', RouteLoader::class)
            ->args([$security['enabled']])
            ->tag('routing.loader');

        if (!$security['enabled']) {
            return;
        }

        $connection = str_contains($security['connection'], '.') ? $security['connection'] : \sprintf('doctrine.dbal.%s_connection', $security['connection']);

        $services->set('switchyard_kit.user_store', UserStore::class)
            ->args([service($connection), $security['table']]);
        $services->alias(UserStore::class, 'switchyard_kit.user_store');

        $services->set('switchyard_kit.user_provider', UserProvider::class)
            ->args([service('switchyard_kit.user_store'), tagged_iterator('switchyard.product')]);
        $services->alias(UserProvider::class, 'switchyard_kit.user_provider');

        $services->set('switchyard_kit.user_manager', UserManager::class)
            ->args([service('switchyard_kit.user_store'), service('security.password_hasher_factory')]);
        $services->alias(UserManager::class, 'switchyard_kit.user_manager');

        $services->set('switchyard_kit.login_listener', LoginListener::class)
            ->args([service('switchyard_kit.user_store')])
            ->tag('kernel.event_listener', ['event' => LoginSuccessEvent::class]);

        $services->set('switchyard_kit.locale_preference', SessionLocalePreference::class)
            ->tag('switchyard_ui.locale_preference');

        $services->set('switchyard_kit.navigation', KitNavigation::class)
            ->args([service('security.authorization_checker')->nullOnInvalid()])
            ->tag('switchyard.navigation');

        $services->set(LoginController::class)
            ->args([service('twig'), service('security.authentication_utils'), service('switchyard_kit.shell_builder'), service('router'), service('security.token_storage')->nullOnInvalid()])
            ->public()
            ->tag('controller.service_arguments');

        $services->set(UserPages::class)
            ->args([
                service('twig'),
                service('router'),
                service('security.authorization_checker'),
                service('security.token_storage'),
                service(FormGuard::class),
                service('switchyard_kit.user_store'),
                service('switchyard_kit.user_manager'),
                tagged_iterator('switchyard.product'),
            ])
            ->public()
            ->tag('controller.service_arguments');

        $services->set('switchyard_kit.command.setup_users', SetupUsersCommand::class)
            ->args([service('switchyard_kit.user_store')])
            ->tag('console.command');
        $services->set('switchyard_kit.command.create_user', CreateUserCommand::class)
            ->args([service('switchyard_kit.user_manager'), service('translator')->nullOnInvalid()])
            ->tag('console.command');
    }

    /**
     * Whether the host turned the suite's users on, read before the configuration is processed.
     */
    private static function usersEnabled(ContainerBuilder $builder): bool
    {
        $enabled = false;

        foreach ($builder->getExtensionConfig('switchyard') as $config) {
            if (\is_array($config) && \is_array($config['security'] ?? null) && \array_key_exists('enabled', $config['security'])) {
                $enabled = (bool) $builder->getParameterBag()->resolveValue($config['security']['enabled']);
            }
        }

        return $enabled;
    }
}
