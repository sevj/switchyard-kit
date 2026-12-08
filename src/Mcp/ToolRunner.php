<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Runs one tool call for the signed-in user: checks the tool is theirs to call and the rate limit, gives the tool
 * its arguments and budget, turns a failure into an answer the agent can read, cuts an answer too long, and logs
 * the call. Knows nothing of the protocol: the server and the tests call it the same way.
 *
 * @internal
 */
final readonly class ToolRunner
{
    public function __construct(
        private ToolCatalog $catalog,
        private CallLimiter $limiter,
        private ?TokenStorageInterface $tokens = null,
        private ?RequestContext $urls = null,
        private ?LoggerInterface $logger = null,
        private int $budgetMs = 2000,
    ) {
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function run(string $name, array $arguments): AgentToolResult
    {
        $user = $this->user();
        $tool = $this->catalog->find($name);
        if (null === $tool) {
            return AgentToolResult::error(\sprintf('There is no tool "%s" for %s: call tools/list for the tools this user may call.', $name, $user));
        }
        $wait = $this->limiter->hit($user);
        if (null !== $wait) {
            $this->logger?->warning('Agent tool call refused for {user}: over the rate limit', ['user' => $user, 'tool' => $name]);

            return AgentToolResult::error(\sprintf('Too many calls this minute for %s: retry in %d seconds.', $user, $wait));
        }

        $definition = $tool->definition();
        $started = AgentToolContext::clock();
        $context = new AgentToolContext(
            $user,
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            $started + $this->budgetMs / 1000,
            $this->catalog->canOpen(...),
            $this->absolute(...),
        );

        try {
            $result = $tool->call(new AgentToolArguments($arguments, $definition->input, $context->now), $context);
        } catch (AgentToolFailure $failure) {
            $result = AgentToolResult::error($failure->getMessage());
        } catch (\Throwable $exception) {
            $this->logger?->error('The agent tool {tool} failed: {message}', ['tool' => $name, 'user' => $user, 'message' => $exception->getMessage(), 'exception' => $exception]);
            $result = AgentToolResult::error(\sprintf('The tool "%s" failed on the server (%s). The error is logged; try another tool or ask a person to look at the application\'s log.', $name, (new \ReflectionClass($exception))->getShortName()));
        }

        $this->logger?->info('Agent tool {tool} called by {user} in {ms} ms', [
            'tool' => $name,
            'user' => $user,
            'arguments' => $arguments,
            'ms' => (int) round((AgentToolContext::clock() - $started) * 1000),
            'error' => $result->error,
        ]);

        return self::cut($result);
    }

    private function user(): string
    {
        return $this->tokens?->getToken()?->getUserIdentifier() ?? 'anonymous';
    }

    private function absolute(string $url): string
    {
        if (!str_starts_with($url, '/') || str_starts_with($url, '//') || null === $this->urls) {
            return $url;
        }
        $scheme = $this->urls->getScheme();
        $port = 'https' === $scheme ? $this->urls->getHttpsPort() : $this->urls->getHttpPort();
        $default = 'https' === $scheme ? 443 : 80;

        return $scheme.'://'.$this->urls->getHost().($port === $default ? '' : ':'.$port).$url;
    }

    private static function cut(AgentToolResult $result): AgentToolResult
    {
        if (\strlen($result->text) <= AgentToolResult::MAX_TEXT) {
            return $result;
        }
        $text = mb_strcut($result->text, 0, AgentToolResult::MAX_TEXT);
        $text = substr($text, 0, (int) strrpos($text, "\n"));

        return new AgentToolResult($text."\n\n(Answer cut: ask for fewer rows with limit, or a shorter period.)", $result->data, $result->error);
    }
}
