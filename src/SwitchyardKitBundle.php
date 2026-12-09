<?php

declare(strict_types=1);

namespace Switchyard\Kit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Type;
use Mcp\Server\Server as McpSdkServer;
use Switchyard\Contracts\Correlation\CausedFactsProviderInterface;
use Switchyard\Contracts\Correlation\CausedObjectsProviderInterface;
use Switchyard\Contracts\Link\LinkActivityProviderInterface;
use Switchyard\Contracts\Link\LinkProviderInterface;
use Switchyard\Contracts\Partner\PartnerSectionProviderInterface;
use Switchyard\Contracts\Signal\AlertRuleLinkInterface;
use Switchyard\Kit\Account\AccountSectionProviderInterface;
use Switchyard\Kit\Activity\ActivityFeed;
use Switchyard\Kit\Activity\ActivityProviderInterface;
use Switchyard\Kit\Attention\AttentionProviderInterface;
use Switchyard\Kit\Command\CreateUserCommand;
use Switchyard\Kit\Command\InstallSkillsCommand;
use Switchyard\Kit\Command\LinksCheckCommand;
use Switchyard\Kit\Command\McpCommand;
use Switchyard\Kit\Command\SetupCommand;
use Switchyard\Kit\Command\SetupPartnersCommand;
use Switchyard\Kit\Command\SetupUsersCommand;
use Switchyard\Kit\Controller\LanguageController;
use Switchyard\Kit\Controller\LoginController;
use Switchyard\Kit\Controller\McpController;
use Switchyard\Kit\Controller\PartnerPages;
use Switchyard\Kit\Controller\SuitePages;
use Switchyard\Kit\Controller\UserPages;
use Switchyard\Kit\Correlation\CausedListProviderInterface;
use Switchyard\Kit\Correlation\CausedObjects;
use Switchyard\Kit\Correlation\ObjectLinks;
use Switchyard\Kit\Doctrine\UtcDateTimeImmutableType;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Health\ProductHealthDetailsProviderInterface;
use Switchyard\Kit\Link\CollectLinkAttributesPass;
use Switchyard\Kit\Link\HostSystem;
use Switchyard\Kit\Link\LinkBlock;
use Switchyard\Kit\Link\LinkCauseResolverInterface;
use Switchyard\Kit\Link\LinkChecker;
use Switchyard\Kit\Link\LinkHealth;
use Switchyard\Kit\Link\LinkNames;
use Switchyard\Kit\Link\LinkOriginProviderInterface;
use Switchyard\Kit\Link\LinkRegistry;
use Switchyard\Kit\Link\LinkSignals;
use Switchyard\Kit\Link\YardPlan;
use Switchyard\Kit\Link\YardView;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\CallLimiter;
use Switchyard\Kit\Mcp\McpServer;
use Switchyard\Kit\Mcp\Token\AccessTokens;
use Switchyard\Kit\Mcp\Token\AccessTokenStore;
use Switchyard\Kit\Mcp\Token\TokenHandler;
use Switchyard\Kit\Mcp\Tool\ActivityTool;
use Switchyard\Kit\Mcp\Tool\HealthTool;
use Switchyard\Kit\Mcp\Tool\LinksTool;
use Switchyard\Kit\Mcp\Tool\ObjectTool;
use Switchyard\Kit\Mcp\Tool\OverviewTool;
use Switchyard\Kit\Mcp\Tool\PartnerTool;
use Switchyard\Kit\Mcp\Tool\SearchTool;
use Switchyard\Kit\Mcp\ToolCatalog;
use Switchyard\Kit\Mcp\ToolRunner;
use Switchyard\Kit\Navigation\KitNavigation;
use Switchyard\Kit\Navigation\NavigationProviderInterface;
use Switchyard\Kit\Partner\PartnerDirectory;
use Switchyard\Kit\Partner\PartnerSearch;
use Switchyard\Kit\Partner\PartnerStore;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Kit\Routing\RouteLoader;
use Switchyard\Kit\Schema\KitSchema;
use Switchyard\Kit\Schema\SchemaHealth;
use Switchyard\Kit\Schema\SchemaProviderInterface;
use Switchyard\Kit\Search\SearchProviderInterface;
use Switchyard\Kit\Search\SuiteSearch;
use Switchyard\Kit\Shell\MarkRenderer;
use Switchyard\Kit\Shell\ProductAccess;
use Switchyard\Kit\Shell\ShellAddonInterface;
use Switchyard\Kit\Shell\ShellBuilder;
use Switchyard\Kit\Storage\DatabaseUsage;
use Switchyard\Kit\Storage\ProductStorage;
use Switchyard\Kit\Suite\GeneralPage;
use Switchyard\Kit\Suite\HostFacts;
use Switchyard\Kit\Suite\OrderedProviders;
use Switchyard\Kit\Suite\Overview;
use Switchyard\Kit\Suite\SuiteProducts;
use Switchyard\Kit\Summary\ProductSummaryProviderInterface;
use Switchyard\Kit\Twig\CausedExtension;
use Switchyard\Kit\Twig\LinkExtension;
use Switchyard\Kit\Twig\ShellExtension;
use Switchyard\Kit\Update\LatestReleases;
use Switchyard\Kit\Update\SuiteVersions;
use Switchyard\Kit\User\CookieLocalePreference;
use Switchyard\Kit\User\DisplayTimezone;
use Switchyard\Kit\User\LoginListener;
use Switchyard\Kit\User\SessionLocalePreference;
use Switchyard\Kit\User\User;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserProvider;
use Switchyard\Kit\User\UserSearch;
use Switchyard\Kit\User\UserStore;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

final class SwitchyardKitBundle extends AbstractBundle
{
    public const string VERSION = '1.10.0';

    protected string $extensionAlias = 'switchyard';

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('products_order')
                    ->info('The order of the products in every list of the suite (launcher, menu, overview, health, search, partners), by product id. A product not named comes after, in the order the application registers it.')
                    ->scalarPrototype()->end()
                    ->defaultValue(OrderedProviders::DEFAULT_ORDER)
                ->end()
                ->scalarNode('timezone')
                    ->info('The time zone dates are shown in, an IANA identifier ("Europe/Paris"), for a user who has not chosen theirs in My account. Only the display: the suite stores in UTC. Null for Twig\'s, else PHP\'s.')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $value): bool => null !== $value && (!\is_string($value) || !DisplayTimezone::valid($value)))
                        ->thenInvalid('%s is not a time zone identifier, such as "Europe/Paris".')
                    ->end()
                ->end()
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
                ->arrayNode('health')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('token')
                            ->defaultNull()
                            ->info('The token monitoring tools send to /switchyard/health.json ("Authorization: Bearer <token>" or ?token=), such as "%env(SWITCHYARD_HEALTH_TOKEN)%". Without one, the endpoint answers 404.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('partners')
                    ->info('Who the partners are, by partner key (the same in every product): name, owner, contacts, links, notes. Editable from /switchyard/partners when partner_storage is on.')
                    ->useAttributeAsKey('key')
                    ->validate()
                        ->ifTrue(static fn (array $partners): bool => [] !== array_filter(array_keys($partners), static fn (int|string $key): bool => !PartnerDirectory::valid((string) $key)))
                        ->thenInvalid('Partner keys are lower-case slugs ([a-z][a-z0-9_-]*): %s')
                    ->end()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('name')->defaultNull()->end()
                            ->scalarNode('owner')->defaultNull()->info('Who, on our side, looks after this partner: an email or a name.')->end()
                            ->scalarNode('notes')->defaultNull()->end()
                            ->arrayNode('contacts')
                                ->arrayPrototype()
                                    ->children()
                                        ->scalarNode('name')->defaultValue('')->end()
                                        ->scalarNode('email')->defaultValue('')->end()
                                        ->scalarNode('phone')->defaultValue('')->end()
                                        ->scalarNode('role')->defaultValue('')->info('technical, business, on-call…')->end()
                                    ->end()
                                ->end()
                            ->end()
                            ->arrayNode('links')->useAttributeAsKey('label')->scalarPrototype()->end()->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('systems')
                    ->info('The host\'s own systems the suite does not know (the ERP\'s database, a shared folder), by key: links name them "system:<key>" and the yard plan draws each as a station. Needs switchyard-contracts.')
                    ->useAttributeAsKey('key')
                    ->validate()
                        ->ifTrue(static fn (array $systems): bool => [] !== array_filter(array_keys($systems), static fn (int|string $key): bool => !PartnerDirectory::valid((string) $key)))
                        ->thenInvalid('System keys are lower-case slugs ([a-z][a-z0-9_-]*): %s')
                    ->end()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('name')->defaultNull()->end()
                            ->enumNode('kind')->values(HostSystem::KINDS)->defaultValue('other')->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('partner_storage')
                    ->canBeEnabled()
                    ->info('Keep what is edited about partners from the screens in a table (switchyard_partner), on top of the configuration. Needs Doctrine DBAL.')
                    ->children()
                        ->scalarNode('connection')->defaultValue('default')->end()
                        ->scalarNode('table')->defaultValue('switchyard_partner')->end()
                    ->end()
                ->end()
                ->arrayNode('search')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('budget_ms')
                            ->defaultValue(250)
                            ->min(10)
                            ->info('How long each product may take to answer the suite search before it is left out.')
                        ->end()
                        ->integerNode('limit')->defaultValue(5)->min(1)->max(20)->info('Results per type of each product (endpoints, keys…); a product shows at most three times this many.')->end()
                    ->end()
                ->end()
                ->arrayNode('mcp')
                    ->canBeEnabled()
                    ->info('The suite\'s MCP server for agents: /switchyard/mcp with personal access tokens, and switchyard:mcp on the console. Read only. Needs switchyard.security, mcp/sdk, symfony/psr-http-message-bridge and a PSR-7 implementation (nyholm/psr7).')
                    ->children()
                        ->arrayNode('products')
                            ->info('The products whose tools agents may call, by id; every installed product when empty. The suite\'s own tools stay.')
                            ->scalarPrototype()->end()
                        ->end()
                        ->integerNode('calls_per_minute')->defaultValue(60)->min(0)->info('Tool calls a user may make in a minute; 0 for no limit.')->end()
                        ->integerNode('budget_ms')->defaultValue(2000)->min(100)->info('How long a tool may take before it answers with what it has.')->end()
                        ->scalarNode('token_table')->defaultValue('switchyard_access_token')->info('The table of the personal access tokens, on the users\' connection.')->end()
                    ->end()
                ->end()
                ->booleanNode('easter_eggs')->defaultTrue()->info('The suite pages\' hidden jokes, such as the little train of the yard plan. False to leave them out.')->end()
                ->arrayNode('updates')
                    ->addDefaultsIfNotSet()
                    ->info('The general page shows each package\'s version and whether a newer one is published, read live from its GitHub tags once the page is shown. Needs symfony/http-client.')
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->info('False for a server that may not call github.com: the versions installed still show.')->end()
                        ->integerNode('cache_ttl')->setDeprecated('sevj/switchyard-kit', '1.8', 'The "%node%" option at "%path%" has no effect any more: the latest versions are read live.')->end()
                        ->arrayNode('packages')
                            ->info('Composer package of a product not named sevj/<id>, by product id.')
                            ->useAttributeAsKey('product')
                            ->scalarPrototype()->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // The kit's own pages (the suite pages, and the login and users when on) get the suite's language
        // like the products': the user's, the configured one or the browser's.
        // The suite's UTC date column, for the products' DBAL tables and Fluxx's entities.
        if ($builder->hasExtension('doctrine')) {
            $builder->prependExtensionConfig('doctrine', ['dbal' => ['types' => [UtcDateTimeImmutableType::NAME => UtcDateTimeImmutableType::class]]]);
        }

        // The application's display zone is Twig's, so that it holds outside requests too (mails sent by a worker).
        // A host that sets twig.date.timezone itself keeps it.
        if ($builder->hasExtension('twig')) {
            foreach (array_reverse($builder->getExtensionConfig('switchyard')) as $raw) {
                if (\is_array($raw) && isset($raw['timezone']) && \is_string($raw['timezone']) && DisplayTimezone::valid($raw['timezone'])) {
                    $builder->prependExtensionConfig('twig', ['date' => ['timezone' => $raw['timezone']]]);
                    break;
                }
            }
        }

        if ($builder->hasExtension('switchyard_ui')) {
            $builder->prependExtensionConfig('switchyard_ui', ['route_prefixes' => ['switchyard_'], 'asset_packages' => ['switchyard' => \dirname(__DIR__).'/public']]);
        }

        if (!self::usersEnabled($builder) || !$builder->hasExtension('security')) {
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
        $builder->registerForAutoconfiguration(ShellAddonInterface::class)->addTag('switchyard.shell_addon');
        $builder->registerForAutoconfiguration(HealthCheckProviderInterface::class)->addTag('switchyard.health');
        $builder->registerForAutoconfiguration(ProductHealthDetailsProviderInterface::class)->addTag('switchyard.health_details');
        $builder->registerForAutoconfiguration(ProductSummaryProviderInterface::class)->addTag('switchyard.summary');
        $builder->registerForAutoconfiguration(ActivityProviderInterface::class)->addTag('switchyard.activity');
        if (interface_exists(CausedFactsProviderInterface::class)) {
            $builder->registerForAutoconfiguration(CausedFactsProviderInterface::class)->addTag('switchyard.caused_facts_provider');
        }
        $builder->registerForAutoconfiguration(AttentionProviderInterface::class)->addTag('switchyard.attention');
        $builder->registerForAutoconfiguration(AccountSectionProviderInterface::class)->addTag('switchyard.account_section');
        $builder->registerForAutoconfiguration(SearchProviderInterface::class)->addTag('switchyard.search');
        $builder->registerForAutoconfiguration(SchemaProviderInterface::class)->addTag('switchyard.schema');
        if (interface_exists(PartnerSectionProviderInterface::class)) {
            $builder->registerForAutoconfiguration(PartnerSectionProviderInterface::class)->addTag('switchyard.partner_section_provider');
        }
        if (interface_exists(CausedObjectsProviderInterface::class)) {
            $builder->registerForAutoconfiguration(CausedObjectsProviderInterface::class)->addTag('switchyard.caused_objects_provider');
        }
        $builder->registerForAutoconfiguration(CausedListProviderInterface::class)->addTag('switchyard.caused_list_provider');
        $builder->registerForAutoconfiguration(AgentToolInterface::class)->addTag('switchyard.agent_tool');

        /** @var array{enabled: bool, connection: string, table: string} $security */
        $security = $config['security'];
        /** @var array{enabled: bool, products: list<string>, calls_per_minute: int, budget_ms: int, token_table: string} $mcp */
        $mcp = $config['mcp'];
        if ($mcp['enabled'] && !$security['enabled']) {
            throw new \LogicException('switchyard.mcp acts for the suite\'s users, with their access tokens: turn switchyard.security on as well.');
        }
        if ($mcp['enabled'] && !class_exists(McpSdkServer::class)) {
            throw new \LogicException('switchyard.mcp needs the MCP SDK: run "composer require mcp/sdk symfony/psr-http-message-bridge nyholm/psr7".');
        }
        $services = $container->services();

        // Every list of the suite reads the products and their providers in the suite's order, not the bundles'.
        /** @var list<string> $order */
        $order = $config['products_order'];
        foreach (['product', 'navigation', 'health', 'summary', 'activity', 'attention', 'account_section', 'search', 'partner_section_provider'] as $tag) {
            $services->set('switchyard_kit.ordered.'.$tag, OrderedProviders::class)
                ->args([tagged_iterator('switchyard.'.$tag), $order, 'product' === $tag ? 'id' : 'product']);
        }

        $services->set('switchyard_kit.shell_builder', ShellBuilder::class)
            ->args([
                service('switchyard_kit.ordered.product'),
                service('switchyard_kit.ordered.navigation'),
                service('router'),
                service('request_stack'),
                param('kernel.environment'),
                service('security.token_storage')->nullOnInvalid(),
                service('switchyard_kit.product_access'),
                service('security.logout_url_generator')->nullOnInvalid(),
                service('switchyard_kit.ordered.attention'),
                service('switchyard_kit.ordered.account_section'),
                service('switchyard_kit.locale_preference'),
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
            // The alerting product (Flagman) registers it; without it, sy_alert_rule_url() gives null.
            ->args([service('switchyard_kit.shell_builder'), service(AlertRuleLinkInterface::class)->nullOnInvalid(), service('switchyard_kit.object_links')->nullOnInvalid(), tagged_iterator('switchyard.shell_addon')])
            ->tag('twig.extension');

        // sy_caused(), sy_caused_objects(): what an object started in the other products; empty without switchyard-contracts.
        if (interface_exists(CausedObjectsProviderInterface::class)) {
            $services->set('switchyard_kit.object_links', ObjectLinks::class)->args([tagged_iterator('switchyard.reference_resolver')]);
            $services->set('switchyard_kit.caused_objects', CausedObjects::class)
                ->args([
                    tagged_iterator('switchyard.caused_objects_provider'),
                    tagged_iterator('switchyard.reference_resolver'),
                    service('logger')->nullOnInvalid(),
                    tagged_iterator('switchyard.caused_list_provider'),
                ])
                ->public();
            $services->alias(CausedObjects::class, 'switchyard_kit.caused_objects')->public();
        }
        $services->set('switchyard_kit.twig.caused', CausedExtension::class)
            ->args([service('switchyard_kit.caused_objects')->nullOnInvalid()])
            ->tag('twig.extension');

        // sy_links(), sy_link_to(), sy_class_links(): empty without switchyard-contracts' Link.
        $services->set('switchyard_kit.twig.links', LinkExtension::class)
            ->args([service('switchyard_kit.link_block')->nullOnInvalid(), service('switchyard_kit.link_names')->nullOnInvalid()])
            ->tag('twig.extension');

        $services->set('switchyard_kit.route_loader', RouteLoader::class)
            ->args([$security['enabled'], '/switchyard', $mcp['enabled']])
            ->tag('routing.loader');

        // Dates in the user's zone: after the firewall (priority 8), which loads the user.
        $services->set('switchyard_kit.display_timezone', DisplayTimezone::class)
            ->args([service('twig'), service('security.token_storage')->nullOnInvalid()])
            ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onRequest', 'priority' => 0])
            ->tag('kernel.reset', ['method' => 'reset']);

        // The language chosen in the user menu: on the user's account, else in the browser.
        $services->set('switchyard_kit.locale_preference', $security['enabled'] ? SessionLocalePreference::class : CookieLocalePreference::class)
            ->tag('switchyard_ui.locale_preference');
        $services->set(LanguageController::class)
            ->args([
                service(FormGuard::class),
                service('switchyard_kit.shell_builder'),
                service('security.token_storage')->nullOnInvalid(),
                service('switchyard_kit.user_manager')->nullOnInvalid(),
            ])
            ->public()
            ->tag('controller.service_arguments');

        $this->loadLinks($config, $container, $builder);
        $this->loadSuitePages($config, $container, $security['enabled']);
        $this->loadPartners($config, $container);
        $this->loadSchema($container);

        if (!$security['enabled']) {
            return;
        }

        $connection = str_contains($security['connection'], '.') ? $security['connection'] : \sprintf('doctrine.dbal.%s_connection', $security['connection']);

        $services->set('switchyard_kit.user_store', UserStore::class)
            ->args([service($connection), $security['table']]);

        $services->set('switchyard_kit.user_provider', UserProvider::class)
            ->args([service('switchyard_kit.user_store'), service('switchyard_kit.ordered.product')]);

        $services->set('switchyard_kit.user_manager', UserManager::class)
            ->args([service('switchyard_kit.user_store'), service('security.password_hasher_factory')]);
        $services->alias(UserManager::class, 'switchyard_kit.user_manager');

        $services->set('switchyard_kit.login_listener', LoginListener::class)
            ->args([service('switchyard_kit.user_store')])
            ->tag('kernel.event_listener', ['event' => LoginSuccessEvent::class]);

        $services->set('switchyard_kit.user_search', UserSearch::class)
            ->args([service('switchyard_kit.user_store'), service('security.authorization_checker'), service('router'), service('translator')->nullOnInvalid()])
            ->tag('switchyard.search');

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
                service('switchyard_kit.ordered.product'),
                $mcp['enabled'] ? service('switchyard_kit.mcp.tokens') : null,
                service('switchyard_kit.display_timezone'),
            ])
            ->public()
            ->tag('controller.service_arguments');

        $services->set('switchyard_kit.schema.users', KitSchema::class)
            ->args([service($connection), KitSchema::USERS, $security['table']])
            ->tag('switchyard.schema', ['priority' => 100]);

        $services->set('switchyard_kit.command.setup_users', SetupUsersCommand::class)
            ->args([service('switchyard_kit.user_store')])
            ->tag('console.command');
        $services->set('switchyard_kit.command.create_user', CreateUserCommand::class)
            ->args([service('switchyard_kit.user_manager'), service('translator')->nullOnInvalid()])
            ->tag('console.command');

        if ($mcp['enabled']) {
            $this->loadMcp($mcp, $container, $connection);
        }
    }

    /**
     * The MCP server for agents (docs/design/mcp.md in switchyard): tokens, the endpoint, the console command and the
     * suite's own tools.
     *
     * @param array{enabled: bool, products: list<string>, calls_per_minute: int, budget_ms: int, token_table: string} $mcp
     */
    private function loadMcp(array $mcp, ContainerConfigurator $container, string $connection): void
    {
        $services = $container->services();

        $services->set('switchyard_kit.mcp.token_store', AccessTokenStore::class)
            ->args([service($connection), $mcp['token_table']]);
        $services->set('switchyard_kit.mcp.tokens', AccessTokens::class)
            ->args([service('switchyard_kit.mcp.token_store')]);
        $services->alias(AccessTokens::class, 'switchyard_kit.mcp.tokens');
        $services->set(TokenHandler::class)
            ->args([service('switchyard_kit.mcp.tokens'), service('switchyard_kit.user_store')]);
        $services->set('switchyard_kit.schema.tokens', KitSchema::class)
            ->args([service($connection), KitSchema::TOKENS, $mcp['token_table']])
            ->tag('switchyard.schema', ['priority' => 100]);

        $services->set('switchyard_kit.mcp.catalog', ToolCatalog::class)
            ->args([tagged_iterator('switchyard.agent_tool'), service('switchyard_kit.suite_products'), [] === $mcp['products'] ? null : $mcp['products']]);
        $services->set('switchyard_kit.mcp.runner', ToolRunner::class)
            ->args([
                service('switchyard_kit.mcp.catalog'),
                inline_service(CallLimiter::class)->args([service('cache.app')->nullOnInvalid(), $mcp['calls_per_minute']]),
                service('security.token_storage')->nullOnInvalid(),
                service('router.request_context')->nullOnInvalid(),
                service('logger')->nullOnInvalid(),
                $mcp['budget_ms'],
            ])
            ->tag('monolog.logger', ['channel' => 'switchyard_mcp']);
        $services->set('switchyard_kit.mcp.server', McpServer::class)
            ->args([service('switchyard_kit.mcp.catalog'), service('switchyard_kit.mcp.runner'), self::VERSION, service('logger')->nullOnInvalid()])
            ->tag('monolog.logger', ['channel' => 'switchyard_mcp']);

        $services->set(McpController::class)
            ->args([service('switchyard_kit.mcp.server'), service('translator')->nullOnInvalid()])
            ->public()
            ->tag('controller.service_arguments');
        $services->set('switchyard_kit.command.mcp', McpCommand::class)
            ->args([service('switchyard_kit.mcp.server'), service('switchyard_kit.user_provider'), service('security.token_storage'), service('translator')->nullOnInvalid()])
            ->tag('console.command');

        $services->set('switchyard_kit.mcp.tool.overview', OverviewTool::class)
            ->args([service('switchyard_kit.suite_products'), service('switchyard_kit.health_report'), service('switchyard_kit.ordered.summary'), service('switchyard_kit.ordered.attention'), service('logger')->nullOnInvalid()])
            ->tag('switchyard.agent_tool');
        $services->set('switchyard_kit.mcp.tool.health', HealthTool::class)
            ->args([service('switchyard_kit.health_report')])
            ->tag('switchyard.agent_tool');
        $services->set('switchyard_kit.mcp.tool.search', SearchTool::class)
            ->args([service('switchyard_kit.suite_search')])
            ->tag('switchyard.agent_tool');
        $services->set('switchyard_kit.mcp.tool.activity', ActivityTool::class)
            ->args([service('switchyard_kit.activity_feed')])
            ->tag('switchyard.agent_tool');
        $services->set('switchyard_kit.mcp.tool.partner', PartnerTool::class)
            ->args([service('switchyard_kit.partners'), service('router')])
            ->tag('switchyard.agent_tool');
        if (interface_exists(CausedObjectsProviderInterface::class)) {
            $services->set('switchyard_kit.mcp.tool.object', ObjectTool::class)
                ->args([
                    service('switchyard_kit.object_links'),
                    service('switchyard_kit.caused_objects'),
                    tagged_iterator('switchyard.object_section_provider'),
                    tagged_iterator('switchyard.caused_facts_provider'),
                    service('logger')->nullOnInvalid(),
                ])
                ->tag('switchyard.agent_tool');
        }
        if (interface_exists(LinkProviderInterface::class)) {
            $services->set('switchyard_kit.mcp.tool.links', LinksTool::class)
                ->args([service(CollectLinkAttributesPass::REGISTRY)])
                ->tag('switchyard.agent_tool');
        }
    }

    /**
     * The overview, the suite's health, the search and the health endpoint (suite.md 2.8).
     *
     * @param array<array-key, mixed> $config
     */
    private function loadSuitePages(array $config, ContainerConfigurator $container, bool $users): void
    {
        /** @var array{token: ?string} $health */
        $health = $config['health'];
        /** @var array{budget_ms: int, limit: int} $search */
        $search = $config['search'];
        /** @var array{enabled: bool, packages: array<string, string>} $updates */
        $updates = $config['updates'];
        $services = $container->services();

        $services->set('switchyard_kit.mark_renderer', MarkRenderer::class)
            ->args([service('switchyard_kit.shell_builder'), service('twig')]);

        $services->set('switchyard_kit.suite_products', SuiteProducts::class)
            ->args([service('switchyard_kit.ordered.product'), service('router'), service('switchyard_kit.product_access')]);

        $services->set('switchyard_kit.health_report', HealthReport::class)
            ->args([service('switchyard_kit.ordered.health'), service('switchyard_kit.suite_products'), service('translator')->nullOnInvalid()])
            ->tag('kernel.reset', ['method' => 'reset']);
        $services->alias(HealthReport::class, 'switchyard_kit.health_report');

        $services->set('switchyard_kit.general_page', GeneralPage::class)
            ->args([
                service('switchyard_kit.suite_products'),
                service('switchyard_kit.health_report'),
                tagged_iterator('switchyard.health_details'),
                service('switchyard_kit.links')->nullOnInvalid(),
                service('logger')->nullOnInvalid(),
                class_exists(Connection::class) ? service('switchyard_kit.product_storage') : null,
                service('switchyard_kit.suite_versions'),
                service('switchyard_kit.host_facts'),
            ]);
        if (class_exists(Connection::class)) {
            $services->set('switchyard_kit.product_storage', ProductStorage::class)
                ->args([service('doctrine.dbal.default_connection')->nullOnInvalid(), tagged_iterator('switchyard.schema'), inline_service(DatabaseUsage::class), service('logger')->nullOnInvalid()]);
        }
        $services->set('switchyard_kit.host_facts', HostFacts::class)
            ->args([
                param('kernel.environment'),
                param('kernel.debug'),
                param('kernel.project_dir'),
                param('kernel.cache_dir'),
                param('kernel.logs_dir'),
                class_exists(Connection::class) ? service('doctrine.dbal.default_connection')->nullOnInvalid() : null,
                service('logger')->nullOnInvalid(),
            ]);
        $services->set('switchyard_kit.latest_releases', LatestReleases::class)
            ->args([
                interface_exists(HttpClientInterface::class) ? service('http_client')->nullOnInvalid() : null,
                $updates['enabled'],
                5.0,
                service('logger')->nullOnInvalid(),
            ]);
        $services->set('switchyard_kit.suite_versions', SuiteVersions::class)
            ->args([service('switchyard_kit.latest_releases'), $updates['packages']]);

        $services->set('switchyard_kit.overview', Overview::class)
            ->args([
                service('switchyard_kit.suite_products'),
                service('switchyard_kit.health_report'),
                service('switchyard_kit.ordered.summary'),
                service('switchyard_kit.ordered.activity'),
                service('logger')->nullOnInvalid(),
            ]);

        $services->set('switchyard_kit.activity_feed', ActivityFeed::class)
            ->args([
                service('switchyard_kit.suite_products'),
                service('switchyard_kit.ordered.activity'),
                tagged_iterator('switchyard.caused_facts_provider'),
                $search['budget_ms'],
                service('logger')->nullOnInvalid(),
            ]);

        $services->set('switchyard_kit.suite_search', SuiteSearch::class)
            ->args([service('switchyard_kit.ordered.search'), service('switchyard_kit.suite_products'), $search['budget_ms'], $search['limit'], service('logger')->nullOnInvalid()]);

        $services->set(SuitePages::class)
            ->args([
                service('twig'),
                service('switchyard_kit.suite_products'),
                service('switchyard_kit.health_report'),
                service('switchyard_kit.general_page'),
                service('switchyard_kit.suite_search'),
                $health['token'],
                service('switchyard_kit.mark_renderer'),
                service('switchyard_kit.yard_view')->nullOnInvalid(),
                service('router'),
                service('switchyard_kit.activity_feed'),
                $config['easter_eggs'],
            ])
            ->public()
            ->tag('controller.service_arguments');

        $services->set('switchyard_kit.navigation', KitNavigation::class)
            ->args([$users, service('security.authorization_checker')->nullOnInvalid()])
            ->tag('switchyard.navigation');
    }

    /**
     * The suite's partner pages: identities from the configuration and the screens, sections from the products.
     *
     * @param array<array-key, mixed> $config
     */
    private function loadPartners(array $config, ContainerConfigurator $container): void
    {
        /** @var array<string, array{name: ?string, owner: ?string, notes: ?string, contacts: list<array{name: string, email: string, phone: string, role: string}>, links: array<string, string>}> $partners */
        $partners = $config['partners'];
        /** @var array{enabled: bool, connection: string, table: string} $storage */
        $storage = $config['partner_storage'];
        $services = $container->services();

        if ($storage['enabled']) {
            if (!class_exists(Connection::class)) {
                throw new \LogicException('switchyard.partner_storage keeps partners with Doctrine DBAL. Run "composer require doctrine/dbal", or turn it off.');
            }
            $connection = str_contains($storage['connection'], '.') ? $storage['connection'] : \sprintf('doctrine.dbal.%s_connection', $storage['connection']);
            $services->set('switchyard_kit.partner_store', PartnerStore::class)
                ->args([service($connection), $storage['table']]);
            $services->set('switchyard_kit.schema.partners', KitSchema::class)
                ->args([service($connection), KitSchema::PARTNERS, $storage['table']])
                ->tag('switchyard.schema', ['priority' => 100]);
            $services->set('switchyard_kit.command.setup_partners', SetupPartnersCommand::class)
                ->args([service('switchyard_kit.partner_store')])
                ->tag('console.command');
        }

        $services->set('switchyard_kit.partners', PartnerDirectory::class)
            ->args([
                $partners,
                service('switchyard_kit.ordered.partner_section_provider'),
                $storage['enabled'] ? service('switchyard_kit.partner_store') : null,
                service('logger')->nullOnInvalid(),
            ]);
        $services->alias(PartnerDirectory::class, 'switchyard_kit.partners');

        $services->set(PartnerPages::class)
            ->args([
                service('twig'),
                service('router'),
                service('switchyard_kit.partners'),
                service(FormGuard::class),
                service('security.authorization_checker')->nullOnInvalid(),
                service('security.token_storage')->nullOnInvalid(),
                service('switchyard_kit.yard_view')->nullOnInvalid(),
            ])
            ->public()
            ->tag('controller.service_arguments');

        $services->set('switchyard_kit.partner_search', PartnerSearch::class)
            ->args([service('switchyard_kit.partners'), service('router'), service('translator')->nullOnInvalid()])
            ->tag('switchyard.search');
    }

    /**
     * One install for every product's tables, and the check that none is behind (storage-plan-2026-11-30.md).
     */
    private function loadSchema(ContainerConfigurator $container): void
    {
        $services = $container->services();

        $services->set('switchyard_kit.schema_health', SchemaHealth::class)
            ->args([
                tagged_iterator('switchyard.schema'),
                service('switchyard_kit.ordered.product'),
                service('cache.app')->nullOnInvalid(),
                service('translator')->nullOnInvalid(),
                300,
                param('kernel.debug'),
            ])
            ->tag('switchyard.health');

        $services->set('switchyard_kit.command.setup', SetupCommand::class)
            ->args([
                tagged_iterator('switchyard.schema'),
                service('switchyard_kit.ordered.product'),
                service('switchyard_kit.schema_health'),
            ])
            ->tag('console.command');

        $services->set('switchyard_kit.command.skills_install', InstallSkillsCommand::class)
            ->args([param('kernel.project_dir')])
            ->tag('console.command');
    }

    public function boot(): void
    {
        parent::boot();

        // For the products that read and write through DBAL without DoctrineBundle's type list.
        if (class_exists(Type::class)) {
            UtcDateTimeImmutableType::register();
        }
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        if (interface_exists(LinkProviderInterface::class)) {
            $container->addCompilerPass(new CollectLinkAttributesPass());
        }
    }

    /**
     * The links between the products and the partners, the check and the yard plan (links.md). Only with
     * switchyard-contracts, where the Link contracts live.
     *
     * @param array<array-key, mixed> $config
     */
    private function loadLinks(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!interface_exists(LinkProviderInterface::class)) {
            return;
        }

        $builder->registerForAutoconfiguration(LinkProviderInterface::class)->addTag('switchyard.link_provider');
        $builder->registerForAutoconfiguration(LinkActivityProviderInterface::class)->addTag('switchyard.link_activity_provider');
        $builder->registerForAutoconfiguration(LinkOriginProviderInterface::class)->addTag('switchyard.link_origin_provider');
        $builder->registerForAutoconfiguration(LinkCauseResolverInterface::class)->addTag('switchyard.link_cause_resolver');

        /** @var array<string, array{name: ?string, kind: string}> $systems */
        $systems = $config['systems'];
        $services = $container->services();

        $services->set(CollectLinkAttributesPass::REGISTRY, LinkRegistry::class)
            ->args([
                tagged_iterator('switchyard.link_provider'),
                tagged_iterator('switchyard.link_activity_provider'),
                tagged_iterator('switchyard.link_origin_provider'),
                [],
                $systems,
                service('logger')->nullOnInvalid(),
                tagged_iterator('switchyard.link_cause_resolver'),
            ])
            ->tag('kernel.reset', ['method' => 'reset']);
        $services->alias(LinkRegistry::class, CollectLinkAttributesPass::REGISTRY);

        $services->set('switchyard_kit.link_checker', LinkChecker::class)
            ->args([
                service(CollectLinkAttributesPass::REGISTRY),
                tagged_iterator('switchyard.reference_resolver'),
                service('switchyard_kit.suite_products'),
                service('switchyard_kit.partners'),
                service('logger')->nullOnInvalid(),
            ])
            ->public();
        $services->alias(LinkChecker::class, 'switchyard_kit.link_checker');

        $services->set('switchyard_kit.link_names', LinkNames::class)
            ->args([tagged_iterator('switchyard.reference_resolver')]);
        $services->set('switchyard_kit.link_block', LinkBlock::class)
            ->args([
                service(CollectLinkAttributesPass::REGISTRY),
                service('switchyard_kit.link_names'),
                service('switchyard_kit.partners'),
                '1 hour',
                service('logger')->nullOnInvalid(),
            ]);

        $services->set('switchyard_kit.yard_plan', YardPlan::class)
            ->args([tagged_iterator('switchyard.reference_resolver')]);
        $services->set('switchyard_kit.yard_view', YardView::class)
            ->args([
                service(CollectLinkAttributesPass::REGISTRY),
                service('switchyard_kit.yard_plan'),
                service('switchyard_kit.suite_products'),
                service('switchyard_kit.partners'),
                '1 hour',
                service('logger')->nullOnInvalid(),
            ]);

        $services->set('switchyard_kit.command.links_check', LinksCheckCommand::class)
            ->args([service(CollectLinkAttributesPass::REGISTRY), service('switchyard_kit.link_checker')])
            ->tag('console.command');

        $services->set('switchyard_kit.link_health', LinkHealth::class)
            ->args([service(CollectLinkAttributesPass::REGISTRY), service('translator')->nullOnInvalid()])
            ->tag('switchyard.health');

        // The undeclared-link signal, for the alerting product (Flagman) when it is installed.
        $services->set('switchyard_kit.link_signals', LinkSignals::class)
            ->args([service(CollectLinkAttributesPass::REGISTRY)])
            ->tag('switchyard.alert_type_provider')
            ->tag('switchyard.signal_state_provider');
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
