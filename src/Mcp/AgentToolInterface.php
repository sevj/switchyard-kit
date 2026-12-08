<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

/**
 * One tool agents can call through the suite's MCP server (/switchyard/mcp, or switchyard:mcp on the console).
 * Services implementing it are tagged `switchyard.agent_tool` automatically.
 *
 * A tool reads: it never changes anything. It answers for the user the agent acts for, who can open the tool's
 * product (the kit checks it before listing or calling the tool). It returns metadata, states, counts, timings and
 * error messages, never business payloads: no request or message bodies, no table rows, no SQL values.
 */
interface AgentToolInterface
{
    public function definition(): AgentTool;

    /**
     * @throws AgentToolFailure when the agent asked for something that cannot be answered: its message is shown to
     *                          the agent as the tool's error
     */
    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult;
}
