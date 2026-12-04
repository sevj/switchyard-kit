<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Partner\PartnerStore;
use Switchyard\Kit\Schema\SchemaHealth;
use Switchyard\Kit\Tests\Fixtures\UsersKernel;
use Switchyard\Kit\Update\LatestReleases;
use Switchyard\Kit\Update\SuiteVersions;
use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserProvider;
use Switchyard\Kit\User\UserStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Twig\Environment;

/**
 * The overview, the suite's health, its JSON endpoint and the search, with two products: alpha (healthy
 * but for one warning, with a summary, activity and search) and beta (critical, slow search).
 */
final class SuitePagesTest extends TestCase
{
    private UsersKernel $kernel;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        @mkdir(\dirname(UsersKernel::database()), 0777, true);
        @unlink(UsersKernel::database());
        $this->kernel = new UsersKernel();
        $this->client = new KernelBrowser($this->kernel);
        $this->client->disableReboot();
        $store = $this->container()->get('switchyard_kit.user_store');
        self::assertInstanceOf(UserStore::class, $store);
        $store->setup();
        $partners = $this->container()->get('switchyard_kit.partner_store');
        self::assertInstanceOf(PartnerStore::class, $partners);
        $partners->setup();
        // The schema check keeps its answer in the cache, which outlives the test database.
        $schema = $this->container()->get('switchyard_kit.schema_health');
        self::assertInstanceOf(SchemaHealth::class, $schema);
        $schema->forget();
        $manager = $this->container()->get('switchyard_kit.user_manager');
        self::assertInstanceOf(UserManager::class, $manager);
        $manager->create('admin@example.com', 'admin-password', 'Admin', suiteAdmin: true);
        $manager->create('viewer@example.com', 'viewer-password', 'Viewer', access: ['alpha' => AccessLevel::Viewer]);
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testWithSeveralProductsTheLoginLandsOnTheOverview(): void
    {
        $this->client->request('GET', '/switchyard/login');
        preg_match('/name="_csrf_token" value="([^"]+)"/', $this->content(), $token);
        $this->client->request('POST', '/switchyard/login', ['_username' => 'viewer@example.com', '_password' => 'viewer-password', '_csrf_token' => $token[1] ?? '']);
        $this->client->request('GET', '/switchyard/login');

        self::assertSame(302, $this->httpStatus());
        self::assertSame('/switchyard', $this->client->getResponse()->headers->get('Location'));
    }

    public function testTheGeneralPageAsksForTheLatestVersionsOnceShown(): void
    {
        // The test kernel has no HTTP client: the table is drawn here as the page draws it with one.
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard');
        self::assertStringContainsString('id="gp-pkgs"', $this->content());
        self::assertStringNotContainsString('data-url="/switchyard/versions"', $this->content(), 'nothing to ask for when the check is off');

        $asked = 0;
        $http = new MockHttpClient(static function () use (&$asked): MockResponse {
            ++$asked;

            return new MockResponse('003e'.str_repeat('a1', 20)." refs/tags/v99.0.0\n0000");
        });
        $versions = new SuiteVersions(new LatestReleases($http));
        self::assertNotSame([], $versions->installed([]));
        self::assertSame(0, $asked, 'showing the page asks nothing');

        $twig = $this->container()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $pending = $twig->render('@SwitchyardKit/suite/_packages.html.twig', ['packages' => $versions->installed([]), 'checking' => true, 'checked' => false]);
        self::assertStringContainsString('data-url="/switchyard/versions"', $pending);
        self::assertStringContainsString('checking…', $pending);
        $checked = $twig->render('@SwitchyardKit/suite/_packages.html.twig', ['packages' => $versions->latest([]), 'checking' => true, 'checked' => true]);
        self::assertStringNotContainsString('data-url', $checked, 'it does not ask again');
        self::assertStringContainsString('v99.0.0', $checked);
    }

    public function testTheLatestVersionsAreServedToThePageAndNeverStored(): void
    {
        $this->client->request('GET', '/switchyard/versions');
        self::assertSame(302, $this->httpStatus(), 'behind the login, as the page');

        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/versions');
        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('id="gp-pkgs"', $this->content());

        $this->client->request('GET', '/switchyard');
        self::assertSame(200, $this->httpStatus(), 'the session is still there');
    }

    public function testTheActivityPageShowsAUnitOfWorkAsOneLineWithWhatItCaused(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/activity');
        self::assertSame(200, $this->httpStatus());
        $page = $this->content();

        self::assertStringContainsString('data-refresh="standard"', $page, 'live');
        self::assertStringContainsString('<a href="/alpha/items/1">sync completed</a>', $page);
        self::assertStringContainsString('<a class="sy-badge warning" href="/beta/sends">beta 3 sends</a>', $page, 'what beta knows the run caused');
        self::assertStringContainsString('<a class="sy-badge bad" href="/beta/problems/7">problem opened during the sync</a>', $page, 'an entry that belongs to the run is folded into it');
        self::assertSame(1, substr_count($page, 'problem opened during the sync'), 'and not shown on its own line');
        self::assertStringContainsString('key rotated', $page);

        $this->client->request('GET', '/switchyard/activity?attention=1');
        $attention = $this->content();
        self::assertStringContainsString('sync failed', $attention);
        self::assertStringNotContainsString('key rotated', $attention);

        $this->client->request('GET', '/switchyard/activity?product=beta');
        self::assertStringNotContainsString('sync completed', $this->content());
        self::assertStringContainsString('problem opened during the sync', $this->content(), 'without its run on the page, an entry shows on its own line');
    }

    public function testTheGeneralPageSaysHowTheSuiteIsThenWhatNeedsSomeoneThenEachProductsHealth(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard');
        $html = $this->content();

        self::assertSame(200, $this->httpStatus());
        // No headline sentence over the page: each problem shows in its product's block, which opens by itself.
        self::assertStringNotContainsString('One critical problem.', $html);
        self::assertStringContainsString('the database does not answer', $html);
        // No list of what needs attention: the suite's block comes first, with what every product shares (the
        // application, the packages), and the problems stay in their products' blocks.
        self::assertStringNotContainsString('id="gp-attention"', $html);
        $suite = substr($html, (int) strpos($html, 'id="switchyard"'), (int) strpos($html, 'id="produits"') - (int) strpos($html, 'id="switchyard"'));
        self::assertStringContainsString('Switchyard and the application', $suite);
        self::assertStringContainsString('<dt>PHP</dt><dd class="sy-m">'.\PHP_VERSION, $suite);
        self::assertStringContainsString('sevj/switchyard-kit', $suite);
        self::assertStringContainsString('not checked', $suite, 'no HTTP client in the test: nothing is asked of GitHub');
        // One block per product, open when it has a problem: its problems, its ok checks folded, its duration,
        // its headline (two facts at most), its facts and its probes.
        self::assertStringContainsString('<details class="sy-panel gp-prod" id="alpha" open>', $html);
        self::assertStringContainsString('2 checks · 2 workers · queue empty</span>', $html);
        self::assertStringNotContainsString('one too many', $html);
        self::assertStringContainsString('+ 1 check ok · workers', $html);
        self::assertStringContainsString('1,3 ms', $html);
        self::assertStringContainsString('doctrine · default', $html);
        self::assertStringContainsString('/alpha/health/ready', $html);
        self::assertStringContainsString('For monitoring tools', $html);
        // The day's figures and the activity are gone.
        self::assertStringNotContainsString('Runs today', $html);
        self::assertStringNotContainsString('key rotated', $html);
        // The kit's menu: the overview, then the yard plan; no health page any more.
        self::assertStringContainsString('href="/switchyard" aria-current="page"', $html);
        self::assertStringNotContainsString('href="/switchyard/health"', $html);
        // The suite bar's field opens switchyard-ui's Ctrl K dialog, with the kit's texts.
        self::assertStringContainsString('data-suite-search="/switchyard/search"', $html);
        preg_match('/data-suite-search-text="([^"]+)"/', $html, $text);
        $texts = json_decode(html_entity_decode($text[1] ?? '', \ENT_QUOTES | \ENT_HTML5), true);
        self::assertIsArray($texts);
        self::assertSame('Search the suite', $texts['label']);
        self::assertSame('%product%: too slow, skipped', $texts['late']);
    }

    public function testAUserOnlySeesTheProductsTheyCanOpen(): void
    {
        $this->login('viewer@example.com');
        $this->client->request('GET', '/switchyard');
        $html = $this->content();

        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('sync failed twice', $html);
        self::assertStringNotContainsString('the database does not answer', $html);
    }

    public function testTheHealthPageMovedToTheGeneralPage(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/health');

        self::assertSame(301, $this->httpStatus());
        self::assertSame('/switchyard#produits', $this->client->getResponse()->headers->get('Location'));
    }

    public function testTheHealthEndpointNeedsItsTokenAndAnswers503WhenACheckIsCritical(): void
    {
        $this->client->request('GET', '/switchyard/health.json');
        self::assertSame(401, $this->httpStatus());

        $this->client->request('GET', '/switchyard/health.json', server: ['HTTP_AUTHORIZATION' => 'Bearer wrong']);
        self::assertSame(401, $this->httpStatus());

        $this->client->request('GET', '/switchyard/health.json', server: ['HTTP_AUTHORIZATION' => 'Bearer health-secret']);
        self::assertSame(503, $this->httpStatus());
        $body = $this->healthBody();
        self::assertSame('critical', $body['status']);
        // The products in their order, each one's worst check first; every product, whoever asks.
        self::assertSame(
            ['switchyard/schema/ok', 'alpha/failed_runs/warning', 'alpha/workers/ok', 'beta/storage/critical'],
            array_map(static fn (array $check): string => $check['product'].'/'.$check['id'].'/'.$check['status'], $body['checks']),
        );

        $this->client->request('GET', '/switchyard/health.json?token=health-secret');
        self::assertSame(503, $this->httpStatus());
    }

    public function testTheSearchCutsLongResultsAndLeavesOutASlowProduct(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/search?q=sync&format=json');
        $body = $this->searchBody();

        self::assertSame(['beta'], $body['late']);
        self::assertSame('alpha', $body['groups'][0]['product']);
        self::assertSame('Items', $body['groups'][0]['type']);
        $results = $body['groups'][0]['results'];
        self::assertCount(5, $results);
        self::assertSame(80, mb_strlen($results[0]['label']));
        self::assertStringEndsWith('…', $results[0]['label']);
        self::assertSame('first line', $results[0]['secondary']);
        // Five per type: the busy Items type doesn't hide Keys.
        self::assertSame('Keys', $body['groups'][1]['type']);
        self::assertCount(1, $body['groups'][1]['results']);
        // The Ctrl K dialog shows each named product's mark, as inline markup.
        self::assertSame(['alpha', 'beta'], array_keys($body['marks']));
        self::assertStringStartsWith('<', $body['marks']['alpha']);
    }

    public function testUsersAppearInTheSearchForSuiteAdminsOnly(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/search?q=viewer@');
        self::assertStringContainsString('switchyard</span> · users', $this->content());
        self::assertStringContainsString('viewer@example.com', $this->content());
        self::assertStringContainsString('beta: too slow, skipped', strip_tags($this->content()));
        self::assertStringContainsString('<svg class="beta-mark"', $this->content(), 'the late product is shown with its mark');

        $this->login('viewer@example.com');
        $this->client->request('GET', '/switchyard/search?q=admin@&format=json');
        $body = $this->searchBody();
        // Alpha answers anything; no users, and beta (which the viewer can't open) isn't even asked.
        self::assertSame(['alpha'], array_values(array_unique(array_column($body['groups'], 'product'))));
        self::assertSame([], $body['late']);
    }

    public function testAShortQueryAsksForMore(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/search?q=a');

        self::assertStringContainsString('Type 2 characters at least.', $this->content());
    }

    private function container(): ContainerInterface
    {
        $this->kernel->boot();
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    private function login(string $email): void
    {
        $provider = $this->container()->get('switchyard_kit.user_provider');
        self::assertInstanceOf(UserProvider::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier($email), 'main');
    }

    /**
     * @return array{status: string, checked_at: string, checks: list<array{product: string, id: string, status: string, label: string, detail: ?string}>}
     */
    private function healthBody(): array
    {
        $body = json_decode($this->content(), true);
        self::assertIsArray($body);

        /** @var array{status: string, checked_at: string, checks: list<array{product: string, id: string, status: string, label: string, detail: ?string}>} $body */
        return $body;
    }

    /**
     * @return array{query: string, count: int, groups: list<array{product: string, type: string, results: list<array{label: string, secondary: ?string, url: string, tone: ?string}>}>, late: list<string>, failed: list<string>, took_ms: int, marks: array<string, string>}
     */
    private function searchBody(): array
    {
        $body = json_decode($this->content(), true);
        self::assertIsArray($body);

        /** @var array{query: string, count: int, groups: list<array{product: string, type: string, results: list<array{label: string, secondary: ?string, url: string, tone: ?string}>}>, late: list<string>, failed: list<string>, took_ms: int, marks: array<string, string>} $body */
        return $body;
    }

    /**
     * @phpstan-impure
     */
    private function httpStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function content(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }
}
