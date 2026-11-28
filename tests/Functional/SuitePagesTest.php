<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Tests\Fixtures\UsersKernel;
use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserProvider;
use Switchyard\Kit\User\UserStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;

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

    public function testTheOverviewShowsWhatNeedsAttentionWorstFirstThenTheCardsAndActivity(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard');
        $html = $this->content();

        self::assertSame(200, $this->httpStatus());
        // Needs attention: beta's critical check before alpha's warning; alpha's ok check is left out.
        self::assertLessThan(strpos($html, 'sync failed twice'), strpos($html, 'the database does not answer'));
        self::assertStringNotContainsString('2 alive', $html);
        // Alpha's card keeps three figures out of four, and its line.
        self::assertStringContainsString('Runs today', $html);
        self::assertStringNotContainsString('Ignored', $html);
        self::assertStringContainsString('Next run', $html);
        // Beta's lines have no time: its card leaves the time column out instead of an empty one.
        self::assertMatchesRegularExpression('~<div class="sy-feed-row" style="grid-template-columns: 10px minmax\(0, 1fr\)"><span class="sy-dot bad"></span><span>Endpoint orders failing</span>~', $html);
        self::assertMatchesRegularExpression('~<div class="sy-feed-row"><time>14:00</time>~', $html);
        // Activity, newest first across products.
        self::assertLessThan(strpos($html, 'key rotated'), strpos($html, 'sync completed'));
        self::assertLessThan(strpos($html, 'sync failed<'), strpos($html, 'key rotated'));
        // The kit's menu leads with the overview and the health page.
        self::assertStringContainsString('href="/switchyard" aria-current="page"', $html);
        self::assertStringContainsString('href="/switchyard/health"', $html);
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
        self::assertStringNotContainsString('key rotated', $html);

        $this->client->request('GET', '/switchyard/health');
        self::assertStringContainsString('sync failed twice', $this->content());
        self::assertStringNotContainsString('the database does not answer', $this->content());
    }

    public function testTheHealthPageGroupsChecksByProductAndCanShowOnlyProblems(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/health');
        $html = $this->content();

        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('CRITICAL', $html);
        self::assertStringContainsString('2 problems', $html);
        self::assertStringContainsString('1 warning · 1 ok', $html);
        self::assertStringContainsString('2 alive', $html);
        self::assertStringContainsString('GET /switchyard/health.json', $html);

        $this->client->request('GET', '/switchyard/health?show=problems');
        self::assertStringNotContainsString('2 alive', $this->content());
        self::assertStringContainsString('sync failed twice', $this->content());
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
            ['alpha/failed_runs/warning', 'alpha/workers/ok', 'beta/storage/critical'],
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
        self::assertStringContainsString('beta: too slow, skipped', $this->content());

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
