<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

/**
 * The answer of a tool: a short Markdown text the agent reads first (a summary line, then the rows), and the same
 * facts as structured data for an agent that processes them. References and absolute URLs go in both.
 */
final readonly class AgentToolResult
{
    /** The longest text an answer may carry, in bytes; beyond it the kit cuts and says so. */
    public const int MAX_TEXT = 24_000;

    /**
     * @param array<string, mixed> $data the structured content: an object, never a list at the top
     */
    public function __construct(
        public string $text,
        public array $data = [],
        public bool $error = false,
    ) {
    }

    public static function error(string $message): self
    {
        return new self($message, error: true);
    }
}
