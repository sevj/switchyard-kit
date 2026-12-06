<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Enum\StructuredContent;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\ToolHandlerInterface;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StdioTransport;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The only class that knows the MCP SDK: it lists the user's tools and hands each call to the ToolRunner, over HTTP
 * (one request, no session) or over stdio (one process for the console command).
 *
 * @internal
 */
final readonly class McpServer
{
    public const string INSTRUCTIONS = <<<'TXT'
        This server reads a running Symfony application through the Switchyard suite: what its products (APIs, workflows,
        partner calls, scheduled jobs, alerts, performance) are doing, what failed, and how one product's object led to
        another's. Every tool reads; none changes anything. Answers never carry business data (no request bodies, no table
        rows, no SQL values).
        Start with switchyard_overview. Objects are named by references "product:type:id": pass any reference an answer
        gives to switchyard_get_object to follow it into the other products. Each object comes with the URL of its screen,
        to give a person.
        TXT;

    public function __construct(
        private ToolCatalog $catalog,
        private ToolRunner $runner,
        private string $version,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        if (!class_exists(PsrHttpFactory::class)) {
            throw new \LogicException('The suite\'s MCP endpoint needs symfony/psr-http-message-bridge and a PSR-7 implementation: run "composer require mcp/sdk symfony/psr-http-message-bridge nyholm/psr7".');
        }
        // The SDK's defaults, except that any host is let in: the SDK only knows localhost, and which hosts the
        // application answers is already Symfony's (trusted_hosts). Another origin is still refused.
        $transport = new StreamableHttpTransport((new PsrHttpFactory())->createRequest($request), logger: $this->logger, middleware: [
            new CorsMiddleware(),
            new DnsRebindingProtectionMiddleware(allowedHosts: ['*']),
        ]);

        return (new HttpFoundationFactory())->createResponse($this->server()->run($transport));
    }

    /**
     * Serves on standard input and output until the client closes them.
     *
     * @param resource $input
     * @param resource $output
     */
    public function serve($input = \STDIN, $output = \STDOUT): void
    {
        $this->server()->run(new StdioTransport($input, $output, $this->logger));
    }

    private function server(): Server
    {
        $builder = Server::builder()
            ->setServerInfo('switchyard', $this->version, 'The Switchyard suite of a Symfony application, read for agents.', title: 'Switchyard')
            ->setInstructions(self::INSTRUCTIONS);
        if (null !== $this->logger) {
            $builder->setLogger($this->logger);
        }

        foreach ($this->catalog->available() as $tool) {
            $definition = $tool->definition();
            $builder->add(
                new Tool(
                    $definition->name,
                    $definition->title,
                    $definition->input->toArray(),
                    $definition->description,
                    new ToolAnnotations($definition->title, readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
                ),
                new class($this->runner, $definition->name) implements ToolHandlerInterface {
                    public function __construct(
                        private readonly ToolRunner $runner,
                        private readonly string $name,
                    ) {
                    }

                    public function execute(array $arguments, ClientGateway $gateway): CallToolResult
                    {
                        $result = $this->runner->run($this->name, $arguments);

                        return new CallToolResult([new TextContent($result->text)], $result->error, [] === $result->data ? StructuredContent::Absent : $result->data);
                    }
                },
            );
        }

        return $builder->build();
    }
}
