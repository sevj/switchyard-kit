<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Switchyard\Kit\SwitchyardKitBundle;
use Switchyard\Ui\Asset\AssetRoutes;
use Switchyard\Ui\SwitchyardUiBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\RouteCollection;

require_once __DIR__.'/SuiteProviders.php';
require_once __DIR__.'/AgentTools.php';

/**
 * A host with the suite's user management on, SQLite, two products and the firewall a host would write.
 */
final class UsersKernel extends Kernel
{
    use MicroKernelTrait {
        loadRoutes as private loadKernelRoutes;
    }
    use RestoresExceptionHandler;

    /**
     * @param array<string, mixed>|null $mcp the switchyard.mcp configuration, off when null
     */
    public function __construct(private readonly int $productCount = 2, private readonly ?array $mcp = null, private readonly ?string $timezone = null)
    {
        parent::__construct('users'.$productCount.(null === $mcp ? '' : 'mcp'.substr(md5(serialize($mcp)), 0, 6)).(null === $timezone ? '' : 'tz'.substr(md5($timezone), 0, 6)), true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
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

    public static function database(): string
    {
        return sys_get_temp_dir().'/switchyard-kit-tests/users.sqlite';
    }

    public static function connection(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => self::database()]);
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
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
        ]);

        $container->extension('twig', ['paths' => [__DIR__.'/templates' => 'Fixtures']]);

        $container->extension('switchyard', [
            'security' => ['enabled' => true, 'connection' => 'switchyard_test.connection'],
            'health' => ['token' => 'health-secret'],
            'search' => ['budget_ms' => 100],
            'partners' => [
                'carrier' => [
                    'name' => 'Carrier Express',
                    'owner' => 'ops@example.com',
                    'contacts' => [['name' => 'Jane Roe', 'email' => 'it@carrier.example', 'role' => 'technical']],
                    'links' => ['status' => 'https://status.carrier.example'],
                ],
                'notary' => ['name' => 'Notary Office'],
            ],
            'partner_storage' => ['enabled' => true, 'connection' => 'switchyard_test.connection'],
            'mcp' => ['enabled' => null !== $this->mcp] + ($this->mcp ?? []),
            'timezone' => $this->timezone,
        ]);

        // The firewall the kit's README gives for the MCP endpoint: stateless, the access token only.
        $mcpFirewall = null === $this->mcp ? [] : ['switchyard_mcp' => [
            'pattern' => '^/switchyard/mcp',
            'stateless' => true,
            'provider' => 'switchyard_users',
            'access_token' => ['token_handler' => 'Switchyard\Kit\Mcp\Token\TokenHandler'],
        ]];

        $container->extension('security', [
            'password_hashers' => ['Switchyard\Kit\User\User' => ['algorithm' => 'auto', 'cost' => 4, 'time_cost' => 3, 'memory_cost' => 10]],
            'firewalls' => $mcpFirewall + [
                'main' => [
                    'pattern' => '^/',
                    'lazy' => true,
                    'provider' => 'switchyard_users',
                    'form_login' => ['login_path' => 'switchyard_login', 'check_path' => 'switchyard_login', 'enable_csrf' => true],
                    'logout' => ['path' => 'switchyard_logout'],
                ],
            ],
            'access_control' => [
                ['path' => '^/switchyard/login', 'roles' => 'PUBLIC_ACCESS'],
                ['path' => '^/switchyard/health\.json', 'roles' => 'PUBLIC_ACCESS'],
                ['path' => '^/sy/assets', 'roles' => 'PUBLIC_ACCESS'],
                ['path' => '^/switchyard/users', 'roles' => 'ROLE_SWITCHYARD_ADMIN'],
                ['path' => '^/beta', 'roles' => 'ROLE_BETA_VIEWER'],
                ['path' => '^/', 'roles' => 'ROLE_USER'],
            ],
        ]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set('switchyard_test.connection', Connection::class)->factory([self::class, 'connection'])->public();
        $services->set(PageController::class)->public();
        $services->set(AlphaProduct::class);
        $services->set(AlphaNavigation::class);
        $services->set(AlphaHealth::class);
        $services->set(AlphaDetails::class);
        $services->set(AlphaSummary::class);
        $services->set(AlphaActivity::class);
        $services->set(AlphaSearch::class);
        $services->set(AlphaAttention::class);
        $services->set(AlphaAccountSection::class);
        $services->set(AlphaPartners::class);

        if ($this->productCount > 1) {
            $services->set(BetaProduct::class);
            $services->set(BetaHealth::class);
            $services->set(BetaSummary::class);
            $services->set(BetaActivity::class);
            $services->set(BetaCausedFacts::class);
            $services->set(SlowSearch::class);
            $services->set(BetaAttention::class);
            $services->set(BetaAccountSection::class);
        }

        if (null !== $this->mcp) {
            $services->set(AlphaItemsTool::class);
            $services->set(BetaSecretTool::class);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'switchyard');
        $routes->add('alpha_home', '/alpha')->controller(PageController::class);
        $routes->add('alpha_items', '/alpha/items')->controller(PageController::class);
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
