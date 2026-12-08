<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

/**
 * A call the tool cannot answer, in a sentence the agent can act on: "No run fluxx:run:01JD… — runs are kept 30 days."
 * The kit returns it to the agent as the tool's error; any other exception is logged and answered with a generic one.
 */
final class AgentToolFailure extends \RuntimeException
{
}
