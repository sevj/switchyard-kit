<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Mcp\McpServer;
use Switchyard\Kit\Mcp\Token\AccessTokens;
use Switchyard\Kit\Mcp\Token\AccessTokenStore;
use Switchyard\Kit\Tests\Fixtures\UsersKernel;
use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\User;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserProvider;
use Switchyard\Kit\User\UserStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class McpTest extends TestCase
{
    private UsersKernel $kernel;
    private KernelBrowser $client;
    private AccessTokens $tokens;

    /** @var array<string, string> by email */
    private array $issued = [];

    protected function setUp(): void
    {
        $this->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testTheEndpointNeedsAValidToken(): void
    {
        $this->rpc(null, 'tools/list');
        $this->assertStatus(401);

        $this->rpc('sy_000000000000_'.str_repeat('a', 43), 'tools/list');
        $this->assertStatus(401);

        [, $expired] = $this->tokens->create($this->user('viewer@example.com'), 'old', 1, new \DateTimeImmutable('-2 days'));
        $this->rpc($expired, 'tools/list');
        $this->assertStatus(401);
    }

    public function testTheEndpointRefusesPlainHttpAwayFromLocalhostAndOtherOrigins(): void
    {
        $token = $this->token('viewer@example.com');
        $this->client->request('POST', 'http://app.example/switchyard/mcp', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'application/json'], '{}');
        $this->assertStatus(403);
        self::assertStringContainsString('HTTPS only', $this->content());

        $this->client->request('POST', 'https://app.example/switchyard/mcp', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ORIGIN' => 'https://evil.example', 'CONTENT_TYPE' => 'application/json'], '{}');
        $this->assertStatus(403);
        self::assertStringContainsString('Invalid Origin', $this->content());

        $list = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => new \stdClass()], \JSON_THROW_ON_ERROR);
        $this->client->request('POST', 'https://app.example/switchyard/mcp', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ORIGIN' => 'https://app.example', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_MCP_PROTOCOL_VERSION' => '2025-11-25'], $list);
        $this->assertStatus(200);
    }

    public function testAUserSeesTheSuitesToolsAndThoseOfTheProductsTheyCanOpen(): void
    {
        $initialize = $this->rpc($this->token('viewer@example.com'), 'initialize', ['protocolVersion' => '2025-11-25', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']]);
        self::assertSame('switchyard', self::at($initialize, 'result.serverInfo.name'));
        self::assertStringContainsString('switchyard_overview', self::text($initialize, 'result.instructions'));

        $names = $this->toolNames('viewer@example.com');
        self::assertContains('switchyard_get_object', $names);
        self::assertContains('alpha_list_items', $names);
        self::assertNotContains('beta_get_secret', $names, 'The viewer cannot open beta.');
        self::assertSame('switchyard_overview', $names[0] ?? null, 'The suite\'s tools come first, the overview at their head.');

        self::assertContains('beta_get_secret', $this->toolNames('admin@example.com'));
    }

    public function testEveryToolIsDeclaredReadOnly(): void
    {
        $list = $this->rpc($this->token('admin@example.com'), 'tools/list');
        foreach (self::rows($list, 'result.tools') as $tool) {
            self::assertTrue(self::at($tool, 'annotations.readOnlyHint'), self::text($tool, 'name').' reads only.');
            self::assertFalse(self::at($tool, 'annotations.destructiveHint'), self::text($tool, 'name').' destroys nothing.');
        }
    }

    public function testAToolAnswersWithTextAndDataAndAbsoluteLinks(): void
    {
        $answer = $this->call('viewer@example.com', 'alpha_list_items', ['limit' => 2, 'period' => '7d']);
        self::assertNotTrue(self::at($answer, 'isError'));
        self::assertStringContainsString('2 items in the last 7d for viewer@example.com', self::text($answer, 'content.0.text'));
        self::assertStringContainsString('[Item 1](http://localhost/alpha/items/1)', self::text($answer, 'content.0.text'));
        self::assertSame(['count' => 2], self::at($answer, 'structuredContent'));
    }

    public function testAToolOfAProductTheUserCannotOpenIsRefused(): void
    {
        $answer = $this->call('viewer@example.com', 'beta_get_secret');
        self::assertTrue(true === self::at($answer, 'isError') || null !== self::at($answer, 'error'), 'beta_get_secret is refused.');
    }

    public function testAFailureReachesTheAgentAsAnErrorWithoutTheServersDetail(): void
    {
        $agent = $this->call('viewer@example.com', 'alpha_list_items', ['fail' => 'agent']);
        self::assertTrue(self::at($agent, 'isError'));
        self::assertSame('No such item: alpha keeps them 7 days.', self::text($agent, 'content.0.text'));

        $server = $this->call('viewer@example.com', 'alpha_list_items', ['fail' => 'server']);
        self::assertTrue(self::at($server, 'isError'));
        self::assertStringContainsString('failed on the server (RuntimeException)', self::text($server, 'content.0.text'));
        self::assertStringNotContainsString('secret', self::text($server, 'content.0.text'));

        $period = $this->call('viewer@example.com', 'alpha_list_items', ['period' => 'last week']);
        self::assertTrue(self::at($period, 'isError'));
        self::assertStringContainsString('"last week" is not a period', self::text($period, 'content.0.text'));
    }

    public function testTheOverviewListsOnlyWhatTheUserCanOpen(): void
    {
        $answer = $this->call('viewer@example.com', 'switchyard_overview');
        self::assertSame(['alpha'], array_column(self::rows($answer, 'structuredContent.products'), 'id'));
        self::assertStringContainsString('Alpha', self::text($answer, 'content.0.text'));

        $admin = $this->call('admin@example.com', 'switchyard_overview');
        self::assertSame(['alpha', 'beta'], array_column(self::rows($admin, 'structuredContent.products'), 'id'));
    }

    public function testTheGenericToolsAnswer(): void
    {
        $health = $this->call('admin@example.com', 'switchyard_get_health', ['status' => 'warning']);
        self::assertNotTrue(self::at($health, 'isError'), self::text($health, 'content.0.text'));
        foreach (self::rows($health, 'structuredContent.checks') as $check) {
            self::assertContains($check['status'] ?? null, ['warning', 'critical']);
        }

        $activity = $this->call('admin@example.com', 'switchyard_list_activity', ['limit' => 5]);
        self::assertNotTrue(self::at($activity, 'isError'), self::text($activity, 'content.0.text'));

        $partners = $this->call('admin@example.com', 'switchyard_get_partner');
        self::assertContains('carrier', array_column(self::rows($partners, 'structuredContent.partners'), 'key'));
        $carrier = $this->call('admin@example.com', 'switchyard_get_partner', ['partner' => 'carrier']);
        self::assertSame('Carrier Express', self::at($carrier, 'structuredContent.name'));
        self::assertSame('ops@example.com', self::at($carrier, 'structuredContent.owner'));
        self::assertStringContainsString('Contact: Jane Roe (technical), it@carrier.example', self::text($carrier, 'content.0.text'));

        $search = $this->call('admin@example.com', 'switchyard_search', ['query' => 'carrier']);
        self::assertNotTrue(self::at($search, 'isError'), self::text($search, 'content.0.text'));

        $object = $this->call('admin@example.com', 'switchyard_get_object', ['reference' => 'alpha:item:404']);
        self::assertTrue(self::at($object, 'isError'));
        self::assertStringContainsString('No product knows alpha:item:404', self::text($object, 'content.0.text'));
    }

    public function testAHostCanOfferOnlySomeProductsTools(): void
    {
        $this->kernel->shutdown();
        $this->boot(['products' => ['beta']]);

        $names = $this->toolNames('admin@example.com');
        self::assertNotContains('alpha_list_items', $names);
        self::assertContains('beta_get_secret', $names);
        self::assertContains('switchyard_overview', $names, 'The suite\'s tools stay.');
    }

    public function testTheRateLimitStopsAnAgentInALoop(): void
    {
        $this->kernel->shutdown();
        $this->boot(['calls_per_minute' => 2]);

        $this->call('viewer@example.com', 'alpha_list_items');
        $this->call('viewer@example.com', 'alpha_list_items');
        $third = $this->call('viewer@example.com', 'alpha_list_items');
        self::assertTrue(self::at($third, 'isError'));
        self::assertStringContainsString('Too many calls this minute', self::text($third, 'content.0.text'));
    }

    public function testAUserCreatesATokenSeenOnceAndRevokesIt(): void
    {
        $this->login('viewer@example.com');
        $this->client->request('GET', '/switchyard/account');
        self::assertStringContainsString('data-access-tokens', $this->content());

        $this->client->request('POST', '/switchyard/account', ['_form' => 'token_create', '_token' => $this->formToken(), 'name' => 'Claude Code', 'days' => '30']);
        $this->assertStatus(200);
        self::assertSame(1, preg_match('/data-new-token.*?<code[^>]*>(sy_[0-9a-f]{12}_[A-Za-z0-9_-]{43})<\/code>/s', $this->content(), $match));
        $token = $match[1] ?? '';
        self::assertNotNull($this->tokens->verify($token));

        $this->client->request('GET', '/switchyard/account');
        self::assertStringNotContainsString($token, $this->content(), 'The token shows once.');
        self::assertStringContainsString('Claude Code', $this->content());

        $this->client->request('POST', '/switchyard/account', ['_form' => 'token_revoke', '_token' => $this->formToken(), 'token' => substr($token, 3, 12)]);
        $this->assertStatus(302);
        self::assertNull($this->tokens->verify($token));
    }

    public function testASuiteAdminSeesAndRevokesAUsersTokens(): void
    {
        [$stored] = $this->tokens->create($this->user('viewer@example.com'), 'Viewer laptop');
        $viewer = $this->user('viewer@example.com');
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/users/'.$viewer->id);
        self::assertStringContainsString('Viewer laptop', $this->content());

        $this->client->request('POST', '/switchyard/users/'.$viewer->id, ['_form' => 'token_revoke', '_token' => $this->formToken(), 'token' => $stored->id]);
        $this->assertStatus(302);
        self::assertSame([], $this->tokens->of($viewer));
    }

    public function testTheConsoleCommandServesAUsersToolsOverStdio(): void
    {
        $command = $this->container()->get('switchyard_kit.command.mcp');
        self::assertInstanceOf(Command::class, $command);
        $tester = new CommandTester($command);
        self::assertSame(Command::INVALID, $tester->execute([]));
        self::assertSame(Command::FAILURE, $tester->execute(['--user' => 'nobody@example.com']));

        $tokens = $this->container()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $viewer = $this->user('viewer@example.com');
        $tokens->setToken(new UsernamePasswordToken($viewer, 'switchyard_mcp', $viewer->getRoles()));
        $server = $this->container()->get('switchyard_kit.mcp.server');
        self::assertInstanceOf(McpServer::class, $server);

        $input = fopen('php://memory', 'r+');
        $written = (string) tempnam(sys_get_temp_dir(), 'mcp');
        $output = fopen($written, 'w');
        self::assertIsResource($input);
        self::assertIsResource($output);
        foreach ([
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']]],
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
        ] as $message) {
            fwrite($input, json_encode($message, \JSON_THROW_ON_ERROR)."\n");
        }
        rewind($input);
        $server->serve($input, $output);

        $names = [];
        foreach (explode("\n", trim((string) file_get_contents($written))) as $line) {
            $answer = json_decode($line, true);
            if (\is_array($answer) && 2 === ($answer['id'] ?? null)) {
                foreach (self::rows($answer, 'result.tools') as $tool) {
                    $names[] = self::text($tool, 'name');
                }
            }
        }
        self::assertContains('alpha_list_items', $names);
        self::assertNotContains('beta_get_secret', $names);
        @unlink($written);
    }

    /**
     * @param array<string, mixed> $mcp
     */
    private function boot(array $mcp = []): void
    {
        @mkdir(\dirname(UsersKernel::database()), 0777, true);
        @unlink(UsersKernel::database());
        $this->issued = [];
        // No rate limit but in its own test: the cache outlives a run, and the tests call more than a minute allows.
        $this->kernel = new UsersKernel(2, $mcp + ['calls_per_minute' => 0]);
        $this->client = new KernelBrowser($this->kernel);
        $this->client->disableReboot();
        $this->store()->setup();
        $tokens = new AccessTokenStore(UsersKernel::connection());
        $tokens->setup();
        $this->tokens = new AccessTokens($tokens);
        $this->manager()->create('admin@example.com', 'admin-password', 'Admin', suiteAdmin: true);
        $this->manager()->create('viewer@example.com', 'viewer-password', 'Viewer', access: ['alpha' => AccessLevel::Viewer]);
    }

    /**
     * @return list<string>
     */
    private function toolNames(string $email): array
    {
        $names = [];
        foreach (self::rows($this->rpc($this->token($email), 'tools/list'), 'result.tools') as $tool) {
            $names[] = self::text($tool, 'name');
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed> the tool's result, or the JSON-RPC answer holding the error
     */
    private function call(string $email, string $tool, array $arguments = []): array
    {
        $answer = $this->rpc($this->token($email), 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);
        $result = $answer['result'] ?? null;

        return \is_array($result) ? self::keyed($result) : $answer;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function rpc(?string $token, string $method, array $params = []): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream'];
        if ('initialize' !== $method) {
            $server['HTTP_MCP_PROTOCOL_VERSION'] = '2025-11-25';
        }
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], \JSON_THROW_ON_ERROR);
        $this->client->request('POST', 'http://localhost/switchyard/mcp', [], [], $server, $body);
        $content = $this->content();
        if (1 === preg_match('/^data: (.+)$/m', $content, $match)) {
            $content = $match[1];
        }
        $decoded = json_decode($content, true);

        return \is_array($decoded) ? self::keyed($decoded) : [];
    }

    /**
     * @param array<mixed> $data
     */
    private static function at(array $data, string $path): mixed
    {
        $value = $data;
        foreach (explode('.', $path) as $key) {
            if (!\is_array($value) || !\array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function text(array $data, string $path): string
    {
        $value = self::at($data, $path);

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<array<string, mixed>>
     */
    private static function rows(array $data, string $path): array
    {
        $rows = [];
        $value = self::at($data, $path);
        foreach (\is_array($value) ? $value : [] as $row) {
            if (\is_array($row)) {
                $rows[] = self::keyed($row);
            }
        }

        return $rows;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function keyed(array $data): array
    {
        $keyed = [];
        foreach ($data as $key => $value) {
            $keyed[(string) $key] = $value;
        }

        return $keyed;
    }

    private function token(string $email): string
    {
        return $this->issued[$email] ??= $this->tokens->create($this->user($email), 'test')[1];
    }

    private function formToken(): string
    {
        self::assertSame(1, preg_match('/name="_form" value="token_(?:create|revoke)".*?name="_token" value="([^"]+)"/s', $this->content(), $match));

        return $match[1] ?? '';
    }

    private function user(string $email): User
    {
        $user = $this->store()->findByEmail($email);
        self::assertNotNull($user);

        return $user;
    }

    private function login(string $email): void
    {
        $provider = $this->container()->get('switchyard_kit.user_provider');
        self::assertInstanceOf(UserProvider::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier($email), 'main');
    }

    private function assertStatus(int $expected): void
    {
        self::assertSame($expected, $this->client->getResponse()->getStatusCode());
    }

    private function content(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    private function store(): UserStore
    {
        $store = $this->container()->get('switchyard_kit.user_store');
        self::assertInstanceOf(UserStore::class, $store);

        return $store;
    }

    private function manager(): UserManager
    {
        $manager = $this->container()->get('switchyard_kit.user_manager');
        self::assertInstanceOf(UserManager::class, $manager);

        return $manager;
    }

    private function container(): ContainerInterface
    {
        $this->kernel->boot();
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
