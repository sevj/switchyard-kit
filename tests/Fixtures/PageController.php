<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final readonly class PageController
{
    public function __construct(private Environment $twig)
    {
    }

    public function __invoke(?string $shellProduct = null): Response
    {
        return new Response($this->twig->render('@Fixtures/page.html.twig', null === $shellProduct ? [] : ['shell_product' => $shellProduct]));
    }
}
