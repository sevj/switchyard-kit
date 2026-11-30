<?php

declare(strict_types=1);

namespace Switchyard\Kit\Controller;

use Switchyard\Kit\Health\HealthCheck;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Link\YardView;
use Switchyard\Kit\Search\SuiteSearch;
use Switchyard\Kit\Shell\MarkRenderer;
use Switchyard\Kit\Suite\Overview;
use Switchyard\Kit\Suite\SuiteProducts;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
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
        private Overview $overview,
        private SuiteSearch $search,
        private ?string $healthToken = null,
        private ?MarkRenderer $marks = null,
        private ?YardView $yard = null,
    ) {
    }

    public function home(Request $request): Response
    {
        $open = array_values(array_filter(explode(',', (string) $request->query->get('open', '')), static fn (string $id): bool => 1 === preg_match('/^[a-z][a-z0-9_]*$/', $id)));

        return new Response($this->twig->render('@SwitchyardKit/suite/home.html.twig', [
            'yard' => $this->yard?->suite($open),
            'attention' => $this->health->attention(),
            'reporting' => [] !== $this->health->byProduct(),
            'cards' => $this->overview->cards(),
            'activity' => $this->overview->activity(),
            'installed' => \count($this->products->all()),
        ]));
    }

    public function health(Request $request): Response
    {
        $problems = 'problems' === $request->query->get('show');
        $byProduct = $this->health->byProduct();

        return new Response($this->twig->render('@SwitchyardKit/suite/health.html.twig', [
            'groups' => $byProduct,
            'shown' => $problems ? array_filter(array_map(static fn (array $checks): array => array_values(array_filter($checks, static fn (HealthCheck $check): bool => $check->status->severity() >= HealthStatus::Warning->severity())), $byProduct)) : $byProduct,
            'status' => $this->health->status(),
            'problems' => $problems,
            'products' => $this->products->all(),
            'json' => null !== $this->healthToken,
        ]));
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
