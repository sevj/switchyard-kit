<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Partner\PartnerStore;
use Switchyard\Kit\Tests\Fixtures\UsersKernel;
use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserProvider;
use Switchyard\Kit\User\UserStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class PartnersTest extends TestCase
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
        $users = $this->container()->get('switchyard_kit.user_store');
        self::assertInstanceOf(UserStore::class, $users);
        $users->setup();
        $partners = $this->container()->get('switchyard_kit.partner_store');
        self::assertInstanceOf(PartnerStore::class, $partners);
        $partners->setup();
        $manager = $this->container()->get('switchyard_kit.user_manager');
        self::assertInstanceOf(UserManager::class, $manager);
        $manager->create('admin@example.com', 'admin-password', 'Admin', suiteAdmin: true);
        $manager->create('operator@example.com', 'operator-password', 'Operator', access: ['alpha' => AccessLevel::Operator]);
        $manager->create('viewer@example.com', 'viewer-password', 'Viewer', access: ['alpha' => AccessLevel::Viewer]);
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testThePartnerListMergesConfigurationAndProductsWorstFirst(): void
    {
        $this->login('viewer@example.com');
        $this->client->request('GET', '/switchyard/partners');

        self::assertSame(200, $this->httpStatus());
        $html = $this->content();
        foreach (['/switchyard/partners/carrier', '/switchyard/partners/bank', '/switchyard/partners/notary'] as $link) {
            self::assertStringContainsString($link, $html);
        }
        self::assertStringNotContainsString('Not A Key', $html);
        self::assertLessThan(strpos($html, 'partners/bank'), strpos($html, 'partners/carrier'));
        self::assertStringContainsString('No ack file since 08:00', $html);
        self::assertStringContainsString('</span>Alpha</span>', $html, 'The products column names each product next to its mark.');
        self::assertStringNotContainsString('New partner', $html);
    }

    public function testAPartnerPageShowsItsIdentityAndEachProductSection(): void
    {
        $this->login('viewer@example.com');
        $this->client->request('GET', '/switchyard/partners/carrier');

        self::assertSame(200, $this->httpStatus());
        $html = $this->content();
        self::assertStringContainsString('Carrier Express', $html);
        self::assertStringContainsString('it@carrier.example', $html);
        self::assertStringContainsString('https://status.carrier.example', $html);
        self::assertStringContainsString('No ack file since 08:00', $html);
        self::assertStringContainsString('since 29/11 08:30', $html);
        self::assertStringContainsString('<polyline', $html);
        self::assertMatchesRegularExpression('#href="/alpha/items/carrier">Open in <span class="sy-product"[^>]*><span class="sy-product-mark"[^>]*>.+?</span>Alpha</span> →</a>#s', $html, 'The section link carries the product\'s mark and name.');
        self::assertStringNotContainsString('/switchyard/partners/carrier/edit', $html);

        $this->client->request('GET', '/switchyard/partners/unknown');
        self::assertSame(404, $this->httpStatus());
    }

    public function testAnOperatorOfAProductThatKnowsThePartnerEditsItFieldByField(): void
    {
        $this->login('operator@example.com');
        $this->client->request('GET', '/switchyard/partners/carrier/edit');
        self::assertSame(200, $this->httpStatus());

        $this->client->request('POST', '/switchyard/partners/carrier/edit', [
            '_token' => $this->token('carrier'),
            'name' => 'Carrier Express',
            'owner' => 'night-ops@example.com',
            'contacts' => "Jane Roe | it@carrier.example | | technical\nOn call | | +33 1 23 45 67 89 | on-call",
            'links' => 'status | https://status.carrier.example',
            'notes' => 'Acks arrive by 8:00.',
        ]);
        self::assertSame(303, $this->httpStatus());

        $this->client->request('GET', '/switchyard/partners/carrier');
        $html = $this->content();
        self::assertStringContainsString('night-ops@example.com', $html);
        self::assertStringContainsString('+33 1 23 45 67 89', $html);
        self::assertStringContainsString('Acks arrive by 8:00.', $html);
        self::assertStringContainsString('edited by operator@example.com', $html);

        $rows = $this->store()->all();
        self::assertNull($rows['carrier']['name'], 'An unchanged configured field stays the configuration\'s.');
        self::assertSame('night-ops@example.com', $rows['carrier']['owner']);

        $this->client->request('POST', '/switchyard/partners/carrier/edit', ['_token' => $this->token('carrier'), 'name' => 'Carrier Express', 'owner' => 'night-ops@example.com', 'reset' => ['owner' => '1']]);
        self::assertNull($this->store()->all()['carrier']['owner']);

        $this->client->request('GET', '/switchyard/partners/notary/edit');
        self::assertSame(403, $this->httpStatus(), 'No product of the operator knows this partner.');
    }

    public function testTheSuiteAdminCreatesAPartnerWithAValidKey(): void
    {
        $this->login('admin@example.com');
        $this->client->request('POST', '/switchyard/partners/new', ['_token' => $this->token('new'), 'key' => 'Acme ERP', 'name' => 'Acme']);
        $invalid = $this->httpStatus();
        $this->client->request('POST', '/switchyard/partners/new', ['_token' => $this->token('new'), 'key' => 'carrier', 'name' => 'Dup']);
        $taken = $this->httpStatus();
        self::assertSame([422, 422], [$invalid, $taken]);

        $this->client->request('POST', '/switchyard/partners/new', ['_token' => $this->token('new'), 'key' => 'acme-erp', 'name' => 'Acme ERP', 'owner' => 'sales@example.com']);
        self::assertSame(303, $this->httpStatus());
        self::assertSame('/switchyard/partners/acme-erp?saved=1', $this->client->getResponse()->headers->get('Location'));

        $this->client->request('GET', '/switchyard/search?q=acme&format=json');
        self::assertStringContainsString('Acme ERP', $this->content());
    }

    private function token(string $key): string
    {
        $this->client->request('GET', 'new' === $key ? '/switchyard/partners/new' : '/switchyard/partners/'.$key.'/edit');
        if (1 !== preg_match('/name="_token" value="([^"]+)"/', $this->content(), $match)) {
            self::fail('No token on the form.');
        }

        return $match[1];
    }

    private function login(string $email): void
    {
        $provider = $this->container()->get('switchyard_kit.user_provider');
        self::assertInstanceOf(UserProvider::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier($email), 'main');
    }

    private function store(): PartnerStore
    {
        $store = $this->container()->get('switchyard_kit.partner_store');
        self::assertInstanceOf(PartnerStore::class, $store);

        return $store;
    }

    private function container(): ContainerInterface
    {
        $this->kernel->boot();
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    private function httpStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function content(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }
}
