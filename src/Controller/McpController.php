<?php

declare(strict_types=1);

namespace Switchyard\Kit\Controller;

use Switchyard\Kit\Mcp\McpServer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * /switchyard/mcp: the suite's MCP server over HTTP, one request at a time and without a session. The host's
 * `switchyard_mcp` firewall has signed the user in from their access token before this runs.
 *
 * @internal
 */
final readonly class McpController
{
    public function __construct(
        private McpServer $server,
        private ?LocaleAwareInterface $translator = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        // Agents read English best, and two users asking the same get the same answer.
        $request->setLocale('en');
        $this->translator?->setLocale('en');

        return $this->server->handle($request);
    }
}
