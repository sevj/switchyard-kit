<?php

declare(strict_types=1);

namespace Switchyard\Kit\Controller;

use Switchyard\Kit\Shell\ShellBuilder;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Twig\Environment;

/**
 * The suite's one login page. The host's firewall handles the form (form_login on this route).
 *
 * @internal
 */
final readonly class LoginController
{
    public function __construct(
        private Environment $twig,
        private AuthenticationUtils $authentication,
        private ShellBuilder $shell,
        private UrlGeneratorInterface $urls,
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    public function __invoke(): Response
    {
        if (null !== $this->tokens?->getToken()?->getUser()) {
            return new RedirectResponse($this->shell->homeUrl());
        }

        return new Response($this->twig->render('@SwitchyardKit/login.html.twig', [
            'brand' => $this->shell->loginBrand(),
            'last_username' => $this->authentication->getLastUsername(),
            'error' => $this->authentication->getLastAuthenticationError(),
            'action' => $this->urls->generate('switchyard_login'),
        ]));
    }
}
