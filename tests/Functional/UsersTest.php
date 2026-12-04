<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Tests\Fixtures\UsersKernel;
use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\LoginListener;
use Switchyard\Kit\User\User;
use Switchyard\Kit\User\UserManager;
use Switchyard\Kit\User\UserProvider;
use Switchyard\Kit\User\UserStore;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Tester\CommandTester;

final class UsersTest extends TestCase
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
        $this->store()->setup();
        $this->manager()->create('admin@example.com', 'admin-password', 'Admin', suiteAdmin: true);
        $this->manager()->create('viewer@example.com', 'viewer-password', 'Viewer', access: ['alpha' => AccessLevel::Viewer]);
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testTheLoginPageLogsAUserIn(): void
    {
        $this->client->request('GET', '/switchyard/login');
        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('class="sy-login"', $this->content());
        self::assertStringContainsString('<span>switchyard</span>', $this->content());

        $this->client->request('POST', '/switchyard/login', ['_username' => 'viewer@example.com', '_password' => 'viewer-password', '_csrf_token' => $this->field('_csrf_token')]);
        self::assertSame(302, $this->httpStatus());

        $this->client->request('GET', '/alpha/items');
        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('href="/switchyard/account"', $this->content());
        self::assertStringContainsString('href="/switchyard/logout"', $this->content());
        self::assertNotNull($this->store()->findByEmail('viewer@example.com')?->lastLoginAt);
    }

    public function testAWrongPasswordOrADisabledUserCantLogIn(): void
    {
        $viewer = $this->user('viewer@example.com');
        $this->manager()->update($viewer, $viewer->displayName, false, $viewer->access, false);

        foreach ([['admin@example.com', 'wrong-password'], ['viewer@example.com', 'viewer-password']] as [$email, $password]) {
            $this->client->request('GET', '/switchyard/login');
            $this->client->request('POST', '/switchyard/login', ['_username' => $email, '_password' => $password, '_csrf_token' => $this->field('_csrf_token')]);
            $this->client->followRedirect();
            self::assertStringContainsString('sy-notice bad', $this->content(), $email);
        }
    }

    public function testRolesFollowTheAccessLevels(): void
    {
        $provider = $this->container()->get('switchyard_kit.user_provider');
        self::assertInstanceOf(UserProvider::class, $provider);

        self::assertSame(['ROLE_USER', 'ROLE_ALPHA_VIEWER'], $provider->loadUserByIdentifier('viewer@example.com')->getRoles());
        self::assertSame(
            ['ROLE_USER', 'ROLE_SWITCHYARD_ADMIN', 'ROLE_ALPHA_VIEWER', 'ROLE_ALPHA_OPERATOR', 'ROLE_BETA_VIEWER', 'ROLE_BETA_OPERATOR'],
            $provider->loadUserByIdentifier('admin@example.com')->getRoles(),
        );
    }

    public function testTheSuiteBarShowsWhatNeedsAttentionInTheProductsTheUserCanOpen(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/alpha/items');
        $page = $this->content();

        self::assertStringContainsString('<a class="sy-bar-health" href="/alpha/items" style="text-decoration: none" data-attention><span class="sy-dot bad"></span>2 critical</a>', $page);
        self::assertStringContainsString('<span class="sy-bar-health"><span class="sy-dot warning"></span>1 beta warning</span>', $page);
        self::assertStringNotContainsString('0 warnings', $page);

        $this->login('viewer@example.com');
        $this->client->request('GET', '/alpha/items');
        self::assertStringContainsString('2 critical', $this->content());
        self::assertStringNotContainsString('1 beta warning', $this->content());
    }

    public function testTheProductsAccountSectionsAreInTheUserMenuAndOnMyAccount(): void
    {
        $this->login('viewer@example.com');
        $this->client->request('GET', '/alpha/items');
        self::assertMatchesRegularExpression('#<a href="/alpha/items" role="menuitem"><svg[^>]*>.*?</svg>My notifications</a>#', $this->content());

        self::assertStringNotContainsString('Beta alerts', $this->content(), 'the viewer cannot open beta');

        $this->client->request('GET', '/switchyard/account');
        self::assertStringContainsString('data-account-sections', $this->content());
        self::assertStringNotContainsString('Beta alerts', $this->content());
        self::assertStringContainsString('<dt><a href="/alpha/items">My notifications</a></dt><dd>What alpha tells you about.</dd>', $this->content());
    }

    public function testTheSuitesOwnPagesAndTheLoginHaveSwitchyardsFavicon(): void
    {
        $this->client->request('GET', '/switchyard/login');
        self::assertMatchesRegularExpression('#<link rel="icon" type="image/svg\+xml" href="(/[^"]*/assets/switchyard/favicon\.svg\?v=[^"]+)">#', $this->content());

        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/users');
        self::assertSame(1, preg_match('#<link rel="icon" type="image/svg\+xml" href="([^"]+)">#', $this->content(), $icon));
        $this->client->request('GET', html_entity_decode($icon[1] ?? ''));
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('<svg', (string) $this->client->getInternalResponse()->getContent());

        // A product's page keeps its own icon, the kit adds none.
        $this->client->request('GET', '/alpha/items');
        self::assertStringNotContainsString('favicon.svg', $this->content());
    }

    public function testASuiteAdminListsTheUsersWithAColumnPerProduct(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/users');

        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('viewer@example.com', $this->content());
        // Each product's column shows its mark before its id.
        self::assertMatchesRegularExpression('~role="columnheader"><span class="sy-product"[^>]*><span class="sy-product-mark"[^>]*>.+?</span>alpha</span>~s', $this->content());
        self::assertMatchesRegularExpression('~role="columnheader"><span class="sy-product"[^>]*><span class="sy-product-mark"[^>]*>.+?</span>beta</span>~s', $this->content());
        // With two products, the users page is the suite's own app, with its own menu.
        self::assertStringContainsString('<span>switchyard</span>', $this->content());
        self::assertStringContainsString('href="/switchyard/users" aria-current="page"', $this->content());
    }

    public function testOthersCantOpenTheUsers(): void
    {
        $this->login('viewer@example.com');
        $this->client->request('GET', '/switchyard/users');

        self::assertSame(403, $this->httpStatus());
    }

    public function testASuiteAdminCreatesAUser(): void
    {
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/users/new');
        $this->client->request('POST', '/switchyard/users/new', [
            '_token' => $this->field('_token'),
            'email' => 'Ops@Example.com',
            'display_name' => 'Ops',
            'password' => 'ops-password',
            'enabled' => '1',
            'access' => ['alpha' => 'operator', 'beta' => 'viewer', 'gamma' => 'operator'],
        ]);

        self::assertSame(302, $this->httpStatus());
        $ops = $this->user('ops@example.com');
        self::assertSame(['alpha' => AccessLevel::Operator, 'beta' => AccessLevel::Viewer], $ops->access);
        self::assertFalse($ops->suiteAdmin);
    }

    public function testAFormWithoutItsTokenIsRefused(): void
    {
        $this->login('admin@example.com');
        $this->client->request('POST', '/switchyard/users/new', ['_token' => 'forged', 'email' => 'x@example.com', 'password' => 'whatever-pw']);

        self::assertSame(403, $this->httpStatus());
        self::assertNull($this->store()->findByEmail('x@example.com'));
    }

    public function testTheLastSuiteAdminStays(): void
    {
        $admin = $this->user('admin@example.com');
        $this->login($admin->email);
        $this->client->request('GET', '/switchyard/users/'.$admin->id);
        $this->client->request('POST', '/switchyard/users/'.$admin->id, ['_token' => $this->field('_token', 1), 'display_name' => 'Admin', 'enabled' => '1']);

        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('The suite needs at least one active suite admin.', $this->content());
        self::assertTrue($this->user('admin@example.com')->suiteAdmin);
    }

    public function testDeletingAUserNeedsTheirEmail(): void
    {
        $viewer = $this->user('viewer@example.com');
        $this->login('admin@example.com');
        $this->client->request('GET', '/switchyard/users/'.$viewer->id.'/delete');
        $token = $this->field('_token');

        $this->client->request('POST', '/switchyard/users/'.$viewer->id.'/delete', ['_token' => $token, 'confirm' => 'someone@example.com']);
        self::assertStringContainsString('Type the user', $this->content());
        self::assertNotNull($this->store()->findByEmail('viewer@example.com'));

        $this->client->request('POST', '/switchyard/users/'.$viewer->id.'/delete', ['_token' => $token, 'confirm' => 'viewer@example.com']);
        self::assertSame(302, $this->httpStatus());
        self::assertNull($this->store()->findByEmail('viewer@example.com'));
    }

    public function testAUserChangesTheirLanguageAndPassword(): void
    {
        $this->login('viewer@example.com');
        $this->client->request('GET', '/switchyard/account');
        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('every screen, read only', $this->content());
        foreach (['amber', 'cobalt', 'raspberry', 'teal', 'iris', 'slate'] as $palette) {
            self::assertStringContainsString('data-palette-choice="'.$palette.'"', $this->content());
        }
        foreach (['low', 'normal', 'high'] as $level) {
            self::assertStringContainsString('data-contrast-choice="'.$level.'"', $this->content());
        }

        $this->client->request('POST', '/switchyard/account', ['_form' => 'profile', '_token' => $this->field('_token'), 'display_name' => 'Vi', 'locale' => 'fr']);
        self::assertSame(302, $this->httpStatus());
        self::assertSame('fr', $this->user('viewer@example.com')->locale);
        self::assertSame('fr', $this->client->getRequest()->getSession()->get(LoginListener::SESSION_LOCALE));

        // switchyard-ui applies the user's language to the next pages.
        $this->client->request('GET', '/switchyard/account');
        self::assertStringContainsString('<h1>Mon compte</h1>', $this->content());
        $token = $this->field('_token', 1);
        $this->client->request('POST', '/switchyard/account', ['_form' => 'password', '_token' => $token, 'current_password' => 'wrong-password', 'new_password' => 'new-password']);
        self::assertStringContainsString('Le mot de passe actuel n&#039;est pas le bon.', $this->content());

        $this->client->request('POST', '/switchyard/account', ['_form' => 'password', '_token' => $token, 'current_password' => 'viewer-password', 'new_password' => 'new-password']);
        self::assertSame(302, $this->httpStatus());
        $hasher = $this->container()->get('security.password_hasher_factory');
        self::assertInstanceOf(\Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface::class, $hasher);
        self::assertTrue($hasher->getPasswordHasher(User::class)->verify($this->user('viewer@example.com')->password, 'new-password'));
    }

    public function testTheCommandsSetUpTheTableAndCreateUsers(): void
    {
        $application = new Application($this->kernel);

        $setup = new CommandTester($application->find('switchyard:user:setup'));
        $setup->execute(['--dump-sql' => true]);
        self::assertStringContainsString('CREATE TABLE switchyard_user', $setup->getDisplay());

        $create = new CommandTester($application->find('switchyard:user:create'));
        $create->execute(['email' => 'cli@example.com', '--password' => 'cli-password', '--access' => ['alpha=operator']]);
        self::assertSame(0, $create->getStatusCode(), $create->getDisplay());
        self::assertSame(['alpha' => AccessLevel::Operator], $this->user('cli@example.com')->access);

        $create->execute(['email' => 'short@example.com', '--password' => 'short']);
        self::assertSame(1, $create->getStatusCode());
        self::assertStringContainsString('8 characters at least', $create->getDisplay());
    }

    public function testAProductListsTheUsersAndImportsOnesWithTheirHash(): void
    {
        $manager = $this->manager();
        self::assertTrue($manager->isSetUp());

        $imported = $manager->import(' Legacy@Example.com ', '$2y$13$legacyhash', 'Legacy', access: ['alpha' => AccessLevel::Operator], createdAt: new \DateTimeImmutable('2024-01-02 03:04:05'));
        self::assertNotNull($imported);
        self::assertSame('legacy@example.com', $imported->email);
        self::assertNull($manager->import('legacy@example.com', '$2y$13$otherhash'), 'an email already taken is left as it is');
        self::assertSame('$2y$13$legacyhash', $manager->findByEmail('LEGACY@example.com')?->password);
        self::assertSame('2024-01-02', $manager->find((int) $imported->id)?->createdAt->format('Y-m-d'));

        $emails = array_map(static fn ($user): string => $user->email, [...$manager->all()]);
        self::assertSame(['admin@example.com', 'legacy@example.com', 'viewer@example.com'], $emails);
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

    private function container(): \Symfony\Component\DependencyInjection\ContainerInterface
    {
        $this->kernel->boot();
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(\Symfony\Component\DependencyInjection\ContainerInterface::class, $container);

        return $container;
    }

    /**
     * Logs in as the provider loads users, so the session's roles match the refreshed user's.
     */
    private function login(string $email): void
    {
        $provider = $this->container()->get('switchyard_kit.user_provider');
        self::assertInstanceOf(UserProvider::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier($email), 'main');
    }

    private function user(string $email): User
    {
        $user = $this->store()->findByEmail($email);
        self::assertNotNull($user);

        return $user;
    }

    private function httpStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function content(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    public function testTheUserMenuChangesTheLanguageAndComesBackToThePage(): void
    {
        $this->login('viewer@example.com');
        $this->client->request('GET', '/alpha/items?page=2');
        self::assertSame(['' => 'true', 'en' => 'false', 'fr' => 'false'], $this->languages());

        $token = $this->languageToken();
        $this->client->request('POST', '/switchyard/language', ['_token' => $token, 'target' => '/alpha/items?page=2', 'locale' => 'fr']);
        self::assertSame(303, $this->httpStatus());
        self::assertSame('/alpha/items?page=2', $this->client->getResponse()->headers->get('Location'));
        self::assertSame('fr', $this->user('viewer@example.com')->locale, 'kept on the account, for the next login');
        self::assertSame('Viewer', $this->user('viewer@example.com')->displayName);

        $this->client->request('GET', '/alpha/items');
        self::assertSame(['' => 'false', 'en' => 'false', 'fr' => 'true'], $this->languages());
        $this->client->request('GET', '/switchyard/account');
        self::assertStringContainsString('<h1>Mon compte</h1>', $this->content());

        foreach (['//evil.example/', '/\\evil.example', 'https://evil.example/'] as $target) {
            $this->client->request('POST', '/switchyard/language', ['_token' => $token, 'target' => $target, 'locale' => '']);
            self::assertSame('/switchyard', $this->client->getResponse()->headers->get('Location'), $target);
        }
        self::assertNull($this->user('viewer@example.com')->locale);

        $this->client->request('POST', '/switchyard/language', ['_token' => $token, 'locale' => 'de']);
        self::assertSame(400, $this->httpStatus());
        $this->client->request('POST', '/switchyard/language', ['_token' => 'forged', 'locale' => 'fr']);
        self::assertSame(403, $this->httpStatus());
    }

    /**
     * @return array<string, string> whether each language button is pressed
     */
    private function languages(): array
    {
        preg_match_all('/form="sy-language" name="locale" value="(\w*)" aria-pressed="(\w+)"/', $this->content(), $matches);

        return array_combine($matches[1], $matches[2]);
    }

    private function languageToken(): string
    {
        self::assertSame(1, preg_match('/<form id="sy-language".*?name="_token" value="([^"]+)"/', $this->content(), $match));

        return $match[1] ?? '';
    }

    private function field(string $name, int $index = 0): string
    {
        preg_match_all('/name="'.preg_quote($name, '/').'" value="([^"]+)"/', $this->content(), $matches);
        self::assertArrayHasKey($index, $matches[1], 'No '.$name.' field.');

        return $matches[1][$index];
    }
}
