<?php

declare(strict_types=1);

namespace Switchyard\Kit\Controller;

use Switchyard\Kit\Activity\ActivityFeed;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Link\YardView;
use Switchyard\Kit\Search\SuiteSearch;
use Switchyard\Kit\Shell\MarkRenderer;
use Switchyard\Kit\Suite\GeneralPage;
use Switchyard\Kit\Suite\SuiteProducts;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * The suite's own pages (suite.md 2.8): the overview, the suite's health, the search, and the health
 * endpoint for monitoring tools.
 *
 * @internal
 */
final readonly class SuitePages
{
    public function __construct(
        private Environment $twig,
        private SuiteProducts $products,
        private HealthReport $health,
        private GeneralPage $general,
        private SuiteSearch $search,
        private ?string $healthToken = null,
        private ?MarkRenderer $marks = null,
        private ?YardView $yard = null,
        private ?UrlGeneratorInterface $urls = null,
        private ?ActivityFeed $activity = null,
        private bool $easterEggs = true,
    ) {
    }

    /**
     * The general page: how the suite is doing, what needs someone, and each product's health.
     */
    public function home(): Response
    {
        return new Response($this->twig->render('@SwitchyardKit/suite/home.html.twig', $this->general->build() + [
            'installed' => \count($this->products->all()),
            'json' => null !== $this->healthToken,
            'yard_available' => null !== $this->yard,
        ]));
    }

    /**
     * The packages' table with their latest versions, which the general page asks for once it is shown.
     */
    public function versions(Request $request): Response
    {
        // Waiting for GitHub must not hold the session: the user's next page would wait too.
        if ($request->hasSession() && $request->getSession()->isStarted()) {
            $request->getSession()->save();
        }

        $response = new Response($this->twig->render('@SwitchyardKit/suite/_packages.html.twig', $this->general->latestPackages() + ['checked' => true]));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * What happened in the suite, live: a unit of work as one line with what it caused, filtered by product or to
     * what needs attention, older pages by a "before" cursor.
     */
    public function activity(Request $request): Response
    {
        if (null === $this->activity) {
            throw new NotFoundHttpException('The activity page is not available.');
        }
        $product = $request->query->getString('product');
        $product = 1 === preg_match('/^[a-z][a-z0-9_]*$/', $product) ? $product : null;
        $before = $request->query->getInt('before');
        $attention = $request->query->getBoolean('attention');
        $page = $this->activity->page($before > 0 ? new \DateTimeImmutable('@'.$before) : null, $product, $attention);

        return new Response($this->twig->render('@SwitchyardKit/suite/activity.html.twig', $page + [
            'product' => $product,
            'attention' => $attention,
            'before' => $before > 0 ? $before : null,
        ]));
    }

    /**
     * The yard plan on its own page.
     */
    public function yard(Request $request): Response
    {
        if (null === $this->yard) {
            throw new NotFoundHttpException('The yard plan needs switchyard-contracts.');
        }
        $open = array_values(array_filter(explode(',', (string) $request->query->get('open', '')), static fn (string $id): bool => 1 === preg_match('/^[a-z][a-z0-9_]*$/', $id)));

        return new Response($this->twig->render('@SwitchyardKit/suite/yard.html.twig', ['yard' => $this->yard->suite($open), 'easter_eggs' => $this->easterEggs]));
    }

    /**
     * The suite's health moved to the general page: its products section.
     */
    public function health(): Response
    {
        $home = $this->urls?->generate('switchyard_home') ?? '/switchyard';

        return new RedirectResponse($home.'#produits', 301);
    }

    public function search(Request $request): Response
    {
        $answer = $this->search->search((string) $request->query->get('q', ''));

        if ('json' === $request->getPreferredFormat() || 'json' === $request->query->get('format')) {
            $marks = [];

            foreach ($answer->products() as $product) {
                $mark = $this->marks?->render($product);

                if (null !== $mark) {
                    $marks[$product] = $mark;
                }
            }

            return new JsonResponse($answer->toArray($marks));
        }

        return new Response($this->twig->render('@SwitchyardKit/suite/search.html.twig', ['answer' => $answer, 'products' => $this->products->all()]));
    }

    /**
     * Every product's checks for monitoring tools, which rarely log in: protected by a token, not by the
     * login, as Tollbooth's health.json is. 503 when a check is critical.
     */
    public function healthJson(Request $request): JsonResponse
    {
        if (null === $this->healthToken) {
            throw new NotFoundHttpException('Set switchyard.health.token to serve /switchyard/health.json.');
        }

        $given = $request->headers->get('Authorization');
        $given = null !== $given && str_starts_with($given, 'Bearer ') ? substr($given, 7) : $request->query->get('token');

        if (!\is_string($given) || !hash_equals($this->healthToken, $given)) {
            return new JsonResponse(['error' => 'A valid token is needed: "Authorization: Bearer <token>" or ?token=.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        $checks = [];

        foreach ($this->health->byProduct(true) as $product => $productChecks) {
            foreach ($productChecks as $check) {
                $checks[] = ['product' => $product, 'id' => $check->id, 'status' => $check->status->value, 'label' => $check->label, 'detail' => $check->detail];
            }
        }

        $status = $this->health->status(null, true);

        return new JsonResponse(
            ['status' => $status->value, 'checked_at' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'checks' => $checks],
            HealthStatus::Critical === $status ? 503 : 200,
            ['Cache-Control' => 'no-store'],
        );
    }
}
