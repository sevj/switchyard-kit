<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Tests\Fixtures\UsersKernel;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserProvider;
use Switchyard\Kit\User\UserRuleException;
use Switchyard\Kit\User\UserStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Twig\Environment;
use Twig\Extension\CoreExtension;

final class DisplayTimezoneTest extends TestCase
{
    private UsersKernel $kernel;
    private KernelBrowser $client;

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testDatesShowInTheApplicationsZoneUntilTheUserChoosesTheirs(): void
    {
        $this->boot('Europe/Paris');
        $this->login();
        $this->client->request('GET', '/switchyard/account');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('Europe/Paris', $this->zone());
        self::assertStringContainsString('the application&#039;s (Europe/Paris)', $this->content());

        $token = $this->field('_token');
        $this->client->request('POST', '/switchyard/account', ['_form' => 'profile', '_token' => $token, 'display_name' => 'Admin', 'locale' => '', 'timezone' => 'Pacific/Kiritimati']);
        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        self::assertSame('Pacific/Kiritimati', $this->manager()->findByEmail('admin@example.com')?->timezone);

        $this->client->request('GET', '/switchyard/account');
        self::assertSame('Pacific/Kiritimati', $this->zone(), 'The user\'s zone wins over the application\'s.');
        self::assertStringContainsString('<option value="Pacific/Kiritimati" selected>', $this->content());
        $twig = $this->container()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        self::assertSame('Europe/Paris', $twig->getExtension(CoreExtension::class)->getTimezone()->getName(), 'Reset after the request, before the next user\'s.');

        $this->client->request('POST', '/switchyard/account', ['_form' => 'profile', '_token' => $this->field('_token'), 'display_name' => 'Admin', 'locale' => '', 'timezone' => '']);
        $this->client->request('GET', '/switchyard/account');
        self::assertSame('Europe/Paris', $this->zone(), 'Back to the application\'s.');
    }

    public function testWithoutAConfiguredZoneTheApplicationsIsTwigsDefault(): void
    {
        $this->boot(null);
        $this->login();
        $this->client->request('GET', '/switchyard/account');
        self::assertSame(date_default_timezone_get(), $this->zone());
    }

    public function testAZoneMustBeAnIdentifier(): void
    {
        $this->boot(null);
        $user = $this->manager()->findByEmail('admin@example.com');
        self::assertNotNull($user);

        $this->expectException(UserRuleException::class);
        $this->manager()->updateTimezone($user, 'Paris');
    }

    public function testAUserIsStillWrittenWhileTheTableLacksTheColumn(): void
    {
        $this->boot(null);
        UsersKernel::connection()->executeStatement('ALTER TABLE switchyard_user DROP COLUMN timezone');
        // A new process: the store has not looked for the column yet.
        $this->kernel->shutdown();
        $this->kernel = new UsersKernel(2, timezone: null);
        $user = $this->manager()->findByEmail('admin@example.com');
        self::assertNotNull($user);
        self::assertNull($user->timezone);

        $this->manager()->updateProfile($user, 'Renamed', null);
        self::assertSame('Renamed', $this->manager()->findByEmail('admin@example.com')?->displayName);
    }

    private function boot(?string $timezone): void
    {
        @mkdir(\dirname(UsersKernel::database()), 0777, true);
        @unlink(UsersKernel::database());
        $this->kernel = new UsersKernel(2, timezone: $timezone);
        $this->client = new KernelBrowser($this->kernel);
        $this->client->disableReboot();
        $store = $this->container()->get('switchyard_kit.user_store');
        self::assertInstanceOf(UserStore::class, $store);
        $store->setup();
        $this->manager()->create('admin@example.com', 'admin-password', 'Admin', suiteAdmin: true);
    }

    private function login(): void
    {
        $provider = $this->container()->get('switchyard_kit.user_provider');
        self::assertInstanceOf(UserProvider::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier('admin@example.com'), 'main');
    }

    /**
     * The zone the page was drawn in: the client resets the services after each request.
     */
    private function zone(): string
    {
        self::assertSame(1, preg_match('/data-timezone="([^"]+)"/', $this->content(), $match));

        return $match[1] ?? '';
    }

    private function field(string $name): string
    {
        self::assertSame(1, preg_match('/name="_form" value="profile".*?name="'.$name.'" value="([^"]+)"/s', $this->content(), $match));

        return $match[1] ?? '';
    }

    private function content(): string
    {
        return (string) $this->client->getResponse()->getContent();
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
