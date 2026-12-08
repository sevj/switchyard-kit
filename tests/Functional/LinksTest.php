<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Contracts\Link\Link;
use Switchyard\Contracts\Signal\SignalState;
use Switchyard\Kit\Link\LinkChecker;
use Switchyard\Kit\Link\LinkProblem;
use Switchyard\Kit\Link\LinkRegistry;
use Switchyard\Kit\Link\LinkSignals;
use Switchyard\Kit\Link\LinkState;
use Switchyard\Kit\Tests\Fixtures\LinksKernel;
use Switchyard\Kit\Tests\Fixtures\PushStep;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Twig\Environment;

/**
 * The links of a host (links.md): declared by the products and by #[Link] attributes, checked, signalled
 * and drawn on the overview's yard plan.
 */
final class LinksTest extends TestCase
{
    private ?LinksKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
    }

    public function testTheProductsAndTheAttributesDeclareTheLinksOnceEach(): void
    {
        $declared = $this->registry()->declared();

        self::assertSame([
            'partner:acme|delivers|alpha:source:orders',
            'alpha:source:orders|starts|beta:job:import',
            'beta:client:crm|sends|partner:crm',
            'beta:job:import|calls|beta:client:crm',
            'beta:job:import|calls|system:legacy_erp',
        ], array_keys($declared));
        self::assertSame('alpha', $declared['partner:acme|delivers|alpha:source:orders']->declaredBy);
        self::assertSame(Link::HOST, $declared['beta:job:import|calls|system:legacy_erp']->declaredBy);
        self::assertSame('nightly', $declared['beta:job:import|calls|system:legacy_erp']->label);
        self::assertSame('Legacy ERP', $this->registry()->systems()['legacy_erp']->name);
    }

    public function testEachLinkGetsItsStateFromWhatWasSeen(): void
    {
        $states = array_map(static fn ($tracked): LinkState => $tracked->state, $this->registry()->tracked(new \DateTimeImmutable('-1 hour')));

        self::assertSame(LinkState::Blocked, $states['partner:acme|delivers|alpha:source:orders']);
        self::assertSame(LinkState::Flowing, $states['alpha:source:orders|starts|beta:job:import']);
        self::assertSame(LinkState::Quiet, $states['beta:client:crm|sends|partner:crm']);
        // Seen with a run as its cause, counted on the declared job.
        self::assertSame(LinkState::Flowing, $states['beta:job:import|calls|beta:client:crm']);
        self::assertArrayNotHasKey('beta:execution:43|calls|beta:client:crm', $states);
        self::assertSame(LinkState::Undeclared, $states['beta:job:import|calls|partner:ghost']);
    }

    public function testTheCheckReportsUndeclaredTrafficAsAWarningUnlessStrict(): void
    {
        $checker = $this->container()->get('switchyard_kit.link_checker');
        self::assertInstanceOf(LinkChecker::class, $checker);

        $relaxed = $checker->check(false, new \DateTimeImmutable('-1 hour'));
        self::assertSame([], array_filter($relaxed, static fn (LinkProblem $problem): bool => $problem->error));
        self::assertContains(LinkProblem::UNDECLARED, array_map(static fn (LinkProblem $problem): string => $problem->code, $relaxed));

        $strict = array_values(array_filter($checker->check(true, new \DateTimeImmutable('-1 hour')), static fn (LinkProblem $problem): bool => $problem->error));
        self::assertCount(1, $strict);
        self::assertStringContainsString('beta:job:import calls partner:ghost', $strict[0]->message);
    }

    public function testASystemTheHostDidNotDeclareFailsTheCheck(): void
    {
        $this->kernel = new LinksKernel(withSystem: false);
        $this->kernel->boot();

        $application = new Application($this->kernel);
        $tester = new CommandTester($application->find('switchyard:links:check'));

        self::assertSame(1, $tester->execute(['--no-traffic' => true]));
        self::assertStringContainsString('"system:legacy_erp" is not declared under switchyard.systems', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
    }

    public function testTheCommandPassesWithoutStrictAndFailsWithIt(): void
    {
        $application = new Application($this->kernel());
        $tester = new CommandTester($application->find('switchyard:links:check'));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('beta:job:import', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['--strict' => true]));
    }

    public function testUndeclaredTrafficIsASignal(): void
    {
        // Without an alerting product, nothing asks for the signals: the service is removed, built here instead.
        $signals = new LinkSignals($this->registry());
        self::assertSame([LinkSignals::UNDECLARED], array_map(static fn ($type): string => $type->id, $signals->alertTypes()));

        $states = iterator_to_array($signals->states(), false);
        self::assertCount(1, $states);
        self::assertInstanceOf(SignalState::class, $states[0]);
        self::assertSame(LinkSignals::UNDECLARED, $states[0]->type);
        self::assertSame(['product' => 'beta', 'kind' => 'calls'], $states[0]->attributes);
    }

    public function testTheYardPageListsEveryLinkInOneTableProblemsFirst(): void
    {
        $client = new KernelBrowser($this->kernel());
        $client->request('GET', '/switchyard/yard');
        $page = \Dom\HTMLDocument::createFromString((string) $client->getResponse()->getContent(), \LIBXML_NOERROR);

        $rows = $page->querySelectorAll('[data-yd-list] [data-yd-row]');
        self::assertGreaterThan(1, \count($rows));
        $groups = array_map(static fn (\Dom\Element $row): string => (string) $row->getAttribute('data-group'), iterator_to_array($rows));
        self::assertSame('problem', $groups[0], 'The problems come first.');
        self::assertSame($groups, array_merge(...array_map(static fn (string $g): array => array_values(array_filter($groups, static fn (string $x): bool => $x === $g)), ['problem', 'flowing', 'quiet'])));
        // A chip per product of the plan and one for the partners and systems; each row knows its pair of the plan.
        self::assertNotNull($page->querySelector('[data-yd-filter="alpha"]'));
        self::assertNotNull($page->querySelector('[data-yd-filter="outside"]'));
        self::assertStringStartsWith('track-', (string) $page->querySelector('[data-yd-row]')?->getAttribute('data-pair'));
    }

    public function testTheYardPageHidesItsTrainUnlessTheEasterEggsAreOff(): void
    {
        $client = new KernelBrowser($this->kernel());
        $client->request('GET', '/switchyard/yard');
        $page = \Dom\HTMLDocument::createFromString((string) $client->getResponse()->getContent(), \LIBXML_NOERROR);

        self::assertNotNull($page->getElementById('yd-egg-loco'));
        // The train runs from station to station: each track knows its two ends.
        self::assertNotSame('', (string) $page->querySelector('.yd-map path.yd-t')?->getAttribute('data-a'));

        $this->kernel = new LinksKernel(easterEggs: false);
        $this->kernel->boot();
        $client = new KernelBrowser($this->kernel);
        $client->request('GET', '/switchyard/yard');

        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertStringNotContainsString('yd-egg', (string) $client->getResponse()->getContent());
    }

    public function testTheYardPageDrawsThePlanWithItsSentence(): void
    {
        $client = new KernelBrowser($this->kernel());
        $client->request('GET', '/switchyard/yard');
        $html = (string) $client->getResponse()->getContent();

        self::assertSame(200, $client->getResponse()->getStatusCode(), $html);
        self::assertStringNotContainsString('tracks blocked', $html);
        self::assertStringContainsString('class="yd-map"', $html);
        // Five links or fewer: every station starts open, with a row per object linking to it.
        self::assertStringContainsString('href="/alpha/items/orders"', $html);
        self::assertStringContainsString('Acme Corp', $html);
        self::assertStringContainsString('Legacy ERP', $html);
        self::assertStringContainsString('yd-t undeclared', $html);
        // No red on the plan: an alert icon marks a problem, on the station, and alone on a partner's track.
        self::assertStringContainsString('class="yd-lbl icon undeclared"', $html);
        self::assertStringContainsString('class="yd-alert"', $html);
    }

    public function testAnObjectsPageShowsItsTracks(): void
    {
        $twig = $this->container()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $block = $twig->createTemplate("{{ sy_links('alpha:source:orders') }}")->render();
        self::assertStringContainsString('What arrives', $block);
        self::assertStringContainsString('Delivered by', $block);
        self::assertStringContainsString('Acme Corp', $block);
        self::assertStringContainsString('What leaves', $block);
        self::assertStringContainsString('href="/beta/items/import"', $block);
        self::assertSame('', trim($twig->createTemplate("{{ sy_links('alpha:source:nothing') }}")->render()), 'nothing without links');

        self::assertStringContainsString('class="sy-chip" href="/alpha/items/orders"', $twig->createTemplate("{{ sy_link_to('alpha:source:orders') }}")->render());
        self::assertSame('beta:client:crm system:legacy_erp', $twig->createTemplate("{{ sy_class_links('".addslashes(PushStep::class)."')|join(' ') }}")->render());
    }

    public function testTheGeneralPageListsTheUndeclaredLinks(): void
    {
        $client = new KernelBrowser($this->kernel());
        $client->request('GET', '/switchyard');
        $html = (string) $client->getResponse()->getContent();

        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('Undeclared links', $html);
        self::assertStringContainsString('beta:job:import calls partner:ghost', $html);
    }

    public function testAPartnerPageShowsOnlyItsLinks(): void
    {
        $client = new KernelBrowser($this->kernel());
        $client->request('GET', '/switchyard/partners/acme');
        $html = (string) $client->getResponse()->getContent();

        self::assertSame(200, $client->getResponse()->getStatusCode(), $html);
        self::assertStringContainsString('Acme Corp', $html);
        self::assertStringNotContainsString('The CRM', $html);
    }

    private function kernel(): LinksKernel
    {
        if (null === $this->kernel) {
            $this->kernel = new LinksKernel();
            $this->kernel->boot();
        }

        return $this->kernel;
    }

    private function container(): ContainerInterface
    {
        $container = $this->kernel()->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    public function testTwoProductsWatchingTheSameTrafficCountItOnce(): void
    {
        $activity = $this->registry()->activity(new \DateTimeImmutable('-1 hour'))['alpha:source:orders|starts|beta:job:import'] ?? self::fail('no activity on the link');

        // Alpha saw 3, beta 3 + 2 in its own entries: the widest view, not 8.
        self::assertSame([5, 1], [$activity->count, $activity->failed]);
        self::assertEqualsWithDelta(time() - 30, $activity->lastAt?->getTimestamp() ?? 0, 5, 'the latest time of both views');
        self::assertFalse($activity->lastFailed(), 'a failure followed by a success: the link flows');
    }

    private function registry(): LinkRegistry
    {
        $registry = $this->container()->get(LinkRegistry::class);
        self::assertInstanceOf(LinkRegistry::class, $registry);

        return $registry;
    }
}
