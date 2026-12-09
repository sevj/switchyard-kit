<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\Tests\Fixtures\TestKernel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class ShellTest extends TestCase
{
    public function testOneProductHasNoSuiteBarAndKeepsTheThemeInTheMenu(): void
    {
        $page = $this->render(1, '/alpha/items');

        self::assertNull($page->querySelector('.sy-bar'));
        self::assertSame('Items · Alpha', $page->querySelector('title')?->textContent);
        self::assertSame('alpha', trim((string) $page->querySelector('.sy-brand span')?->textContent));
        self::assertNotNull($page->querySelector('.sy-brand .alpha-mark'));
        self::assertSame('/alpha', $page->querySelector('.sy-brand')?->getAttribute('href'));
        self::assertNotNull($page->querySelector('.sy-side .test-side-header'));
        self::assertNotNull($page->querySelector('.sy-side-foot .sy-theme [data-theme-choice="auto"]'));
        self::assertNotNull($page->querySelector('.sy-side-foot .state'));
        self::assertStringContainsString('alpha 1.2.0 · symfony ', (string) $page->querySelector('.sy-side-foot')?->textContent);
        self::assertStringStartsWith('/sy/assets/ui/switchyard.css?v=', (string) $page->querySelector('link[rel="stylesheet"]')?->getAttribute('href'));
        $stylesheets = array_map(static fn (\Dom\Element $link): string => (string) $link->getAttribute('href'), iterator_to_array($page->querySelectorAll('link[rel="stylesheet"]')));
        self::assertSame('/product.css', end($stylesheets), 'A product stylesheet loads after the UI\'s.');
        self::assertSame('/', $page->querySelector('.sy-top .sy-search kbd')?->textContent);
        self::assertSame('test1', trim((string) $page->querySelector('.sy-top .sy-env')?->textContent));
        self::assertNotNull($page->querySelector('.sy-top .sy-env .sy-dot.warning'));
        $toggle = $page->querySelector('.sy-top [data-nav-toggle]');
        self::assertSame('sy-side', $toggle?->getAttribute('aria-controls'), 'On a phone, the menu toggle opens the sidebar.');
        self::assertNotNull($page->querySelector('nav#sy-side.sy-side'));
        self::assertNotNull($page->querySelector('.sy-main .test-body'));
    }

    public function testTheMenuShowsVisibleItemsBySectionWithTheActiveOne(): void
    {
        $page = $this->render(1, '/alpha/items/42');

        $items = $page->querySelectorAll('.sy-side .sy-nav');
        self::assertCount(5, $items);
        self::assertSame(['Overview', 'Items3', 'Settings0', 'Books', 'Poems'], array_map(static fn (\Dom\Element $item): string => trim($item->textContent ?? ''), iterator_to_array($items)));
        self::assertCount(2, $page->querySelectorAll('.sy-side .sy-sep'));
        self::assertSame('Admin', $page->querySelector('.sy-side .sy-side-label')?->textContent);

        self::assertCount(1, $page->querySelectorAll('.sy-nav.on'));
        $active = $page->querySelector('.sy-nav.on');
        self::assertNotNull($active);
        self::assertSame('/alpha/items', $active->getAttribute('href'));
        self::assertSame('page', $active->getAttribute('aria-current'));
        self::assertSame('count running', $active->querySelector('.count')?->getAttribute('class'));
        self::assertStringEndsWith('#map', (string) $page->querySelector('.sy-nav[href="/alpha"] .sy-icon use')?->getAttribute('href'));
        self::assertNotNull($page->querySelector('.sy-nav[href="/alpha/items/settings"] .inline-icon'));
        self::assertSame('count', $page->querySelector('.sy-nav[href="/alpha/items/settings"] .count')?->getAttribute('class'));
    }

    public function testSectionsWithinASectionFoldAndTheCurrentOneOpens(): void
    {
        $page = $this->render(1, '/alpha/items/books');

        $library = $page->querySelector('.sy-side details[data-nav-group="alpha/Library"]');
        self::assertNotNull($library);
        self::assertTrue($library->hasAttribute('open'));
        self::assertTrue($library->hasAttribute('data-nav-current'));
        self::assertSame('Library2', preg_replace('/\s+/', '', $page->querySelector('details[data-nav-group="alpha/Library"] > summary')->textContent ?? ''));

        $books = $page->querySelector('details[data-nav-group="alpha/Library"] > details[data-nav-group="alpha/Library/Books"]');
        self::assertNotNull($books);
        self::assertTrue($books->hasAttribute('open'));
        self::assertSame('/alpha/items/books', $page->querySelector('details[data-nav-group="alpha/Library/Books"] > .sy-nav.on')?->getAttribute('href'));

        $poems = $page->querySelector('details[data-nav-group="alpha/Library/Books"] > details[data-nav-group="alpha/Library/Books/Poems"]');
        self::assertNotNull($poems);
        self::assertFalse($poems->hasAttribute('open'));

        self::assertNull($page->querySelector('[data-nav-group="alpha/Library/Empty"]'), 'a section left with no entry is not shown');
        self::assertNull($page->querySelector('[data-nav-filter]'), 'a short menu has no filter');
        self::assertNull($page->querySelector('details[data-nav-group="alpha//"]'), 'a top-level section folds only when asked to');
    }

    public function testFoldedSectionsAwayFromTheCurrentPageAreLeftToTheBrowser(): void
    {
        $page = $this->render(1, '/alpha');

        $library = $page->querySelector('details[data-nav-group="alpha/Library"]');
        self::assertNotNull($library);
        self::assertFalse($library->hasAttribute('open'));
        self::assertFalse($library->hasAttribute('data-nav-current'));
    }

    public function testTheDefaultRuleMakesTheItemOfTheCurrentRouteActive(): void
    {
        $page = $this->render(1, '/alpha');

        self::assertSame('/alpha', $page->querySelector('.sy-nav.on')?->getAttribute('href'));
    }

    public function testTwoProductsShowTheSuiteBarAndTheLauncher(): void
    {
        $page = $this->render(2, '/alpha/items');

        self::assertNotNull($page->querySelector('.sy-bar .sy-bar-brand'));
        self::assertNotNull($page->querySelector('.sy-bar details.sy-launcher[data-menu] > summary.sy-launch'));
        self::assertCount(2, $page->querySelectorAll('.sy-bar .sy-launcher .sy-menu a[role="menuitem"]'));
        $alpha = $page->querySelector('.sy-launcher .sy-menu a[href="/alpha"]');
        $beta = $page->querySelector('.sy-launcher .sy-menu a[href="/beta"]');
        self::assertNotNull($alpha);
        self::assertNotNull($beta);
        self::assertSame('page', $alpha->getAttribute('aria-current'));
        self::assertNull($alpha->querySelector('.sy-badge'));
        self::assertSame('devmode', $beta->querySelector('.sy-badge')?->textContent, 'A development product says so.');
        self::assertSame('3 items waiting', $alpha->querySelector('small')?->textContent);
        self::assertNull($beta->getAttribute('aria-current'));
        self::assertNull($beta->querySelector('small'));
        self::assertNotNull($beta->querySelector('.beta-mark'));
        // Without a logged-in user there is no user menu: the theme switch stays in the side menu.
        self::assertNull($page->querySelector('.sy-bar .sy-bar-user'));
        self::assertNotNull($page->querySelector('.sy-side-foot .sy-theme'));
    }

    public function testWithTwoProductsTheThemeMovesIntoTheUserMenu(): void
    {
        $page = $this->render(2, '/alpha/items', user: 'ops@example.com');

        self::assertSame('OPops@example.com', $page->querySelector('.sy-bar .sy-bar-user')?->textContent);
        self::assertNotNull($page->querySelector('.sy-bar .sy-user .sy-menu .sy-theme'));
        self::assertNull($page->querySelector('.sy-side-foot .sy-theme'));
    }

    public function testWithOneProductTheUserMenuStaysOut(): void
    {
        $page = $this->render(1, '/alpha/items', user: 'ops@example.com');

        self::assertNull($page->querySelector('.sy-bar'));
        self::assertNotNull($page->querySelector('.sy-side-foot .sy-theme'));
    }

    public function testTheLauncherListsOnlyTheProductsTheUserCanOpen(): void
    {
        $page = $this->render(2, '/alpha/items', user: 'viewer@example.com', roles: ['ROLE_USER'], secured: true);

        self::assertSame(['/alpha'], $this->launcherLinks($page));
        // The suite bar still shows: two products are installed.
        self::assertNotNull($page->querySelector('.sy-bar'));
    }

    public function testTheLauncherListsAProductOnceTheUserMayOpenIt(): void
    {
        $page = $this->render(2, '/alpha/items', user: 'ops@example.com', roles: ['ROLE_BETA'], secured: true);

        self::assertSame(['/alpha', '/beta'], $this->launcherLinks($page));
    }

    public function testAnonymousVisitorsOnlySeeOpenProducts(): void
    {
        self::assertSame(['/alpha'], $this->launcherLinks($this->render(2, '/alpha/items', secured: true)));
    }

    public function testWithoutAccessRulesEveryProductIsListed(): void
    {
        self::assertSame(['/alpha', '/beta'], $this->launcherLinks($this->render(2, '/alpha/items', user: 'viewer@example.com', roles: ['ROLE_USER'])));
    }

    public function testTheTemplatedCurrentProductStaysListed(): void
    {
        $page = $this->render(2, '/alpha/as-beta', user: 'viewer@example.com', roles: ['ROLE_USER'], secured: true);

        self::assertSame(['/alpha', '/beta'], $this->launcherLinks($page));
    }

    public function testTheCurrentProductFollowsTheRoutePrefix(): void
    {
        $page = $this->render(2, '/beta');

        self::assertSame('beta', trim((string) $page->querySelector('.sy-brand span')?->textContent));
        self::assertSame('Items · Beta', $page->querySelector('title')?->textContent);
        self::assertCount(0, $page->querySelectorAll('.sy-side .sy-nav'));
        self::assertSame('page', $page->querySelector('.sy-launcher a[href="/beta"]')?->getAttribute('aria-current'));
    }

    public function testAPageCanNameItsProduct(): void
    {
        $page = $this->render(2, '/alpha/as-beta');

        self::assertSame('beta', trim((string) $page->querySelector('.sy-brand span')?->textContent));
    }

    public function testStringsAreTranslated(): void
    {
        $page = $this->render(2, '/alpha/items', 'fr');

        self::assertSame('Produits installés', $page->querySelector('.sy-launcher .lbl')?->textContent);
        self::assertSame('Vue d\'ensemble', trim((string) $page->querySelector('.sy-nav[href="/alpha"]')?->textContent));
        self::assertSame('clair', $page->querySelector('.sy-theme [data-theme-choice="light"]')?->textContent);
        self::assertSame('fr', $page->documentElement?->getAttribute('lang'));
    }

    public function testTheSuitePagesFollowTheBrowsersLanguageWithoutTheSuitesUsers(): void
    {
        $kernel = new TestKernel(2);
        $request = Request::create('/switchyard');
        $request->headers->set('Accept-Language', 'fr-FR,fr;q=0.9');
        $response = $kernel->handle($request);
        $kernel->shutdown();

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('<h2>Produits</h2>', (string) $response->getContent());
    }

    public function testTheBrowserKeepsTheLanguageWithoutTheSuitesUsers(): void
    {
        // A kernel per request: the second one would reset the token.
        $handle = static function (Request $request): Response {
            $kernel = new TestKernel(2);
            $kernel->boot();
            $tokens = $kernel->getContainer()->get('security.token_storage');
            self::assertInstanceOf(TokenStorage::class, $tokens);
            $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('host@example.com', null), 'main'));
            $response = $kernel->handle($request);
            $kernel->shutdown();

            return $response;
        };
        $page = \Dom\HTMLDocument::createFromString((string) $handle(Request::create('/switchyard'))->getContent(), \LIBXML_NOERROR);
        self::assertCount(3, $page->querySelectorAll('.sy-user .sy-menu button[form="sy-language"]'));
        $fields = [];
        foreach ($page->querySelectorAll('#sy-language input') as $input) {
            $fields[(string) $input->getAttribute('name')] = (string) $input->getAttribute('value');
        }

        $response = $handle(Request::create('/switchyard/language', 'POST', $fields + ['locale' => 'fr']));
        self::assertSame(303, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('/switchyard', $response->headers->get('Location'));
        $cookie = $response->headers->getCookies()[0];
        self::assertSame(['switchyard_locale', 'fr'], [$cookie->getName(), $cookie->getValue()]);

        $french = (string) $handle(Request::create('/switchyard', cookies: ['switchyard_locale' => 'fr']))->getContent();
        self::assertStringContainsString('<h2>Produits</h2>', $french);
        self::assertStringContainsString('value="fr" aria-pressed="true"', $french);

        $auto = $handle(Request::create('/switchyard/language', 'POST', $fields + ['locale' => '']));
        self::assertTrue($auto->headers->getCookies()[0]->isCleared());
    }

    /**
     * @return list<string>
     */
    private function launcherLinks(\Dom\HTMLDocument $page): array
    {
        return array_values(array_map(static fn (\Dom\Element $link): string => (string) $link->getAttribute('href'), iterator_to_array($page->querySelectorAll('.sy-launcher .sy-menu a[role="menuitem"]'))));
    }

    public function testAProductAddsItsMarkupToEveryPage(): void
    {
        $page = $this->render(1, '/alpha/items');

        $addon = $page->querySelector('body > .alpha-addon');
        self::assertNotNull($addon, 'A shell addon is printed in the body, outside the page\'s own markup.');
        self::assertNull($page->querySelector('.sy-main .alpha-addon'));
    }

    /**
     * @param list<string> $roles
     */
    private function render(int $products, string $path, string $locale = 'en', ?string $user = null, array $roles = [], bool $secured = false): \Dom\HTMLDocument
    {
        $kernel = new TestKernel($products, $secured);

        if (null !== $user) {
            $kernel->boot();
            $tokens = $kernel->getContainer()->get('security.token_storage');
            self::assertInstanceOf(TokenStorage::class, $tokens);
            $tokens->setToken(new UsernamePasswordToken(new InMemoryUser($user, null, $roles), 'main', $roles));
        }

        $request = Request::create($path);
        $request->setDefaultLocale($locale);
        $request->setLocale($locale);
        $response = $kernel->handle($request);
        $kernel->shutdown();

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return \Dom\HTMLDocument::createFromString((string) $response->getContent(), \LIBXML_NOERROR);
    }
}
