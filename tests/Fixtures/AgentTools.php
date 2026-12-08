<?php

declare(strict_types=1);

namespace Switchyard\Kit\Tests\Fixtures;

use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolFailure;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;

/**
 * A product's tool: lists alpha's items, fails on demand.
 */
final class AlphaItemsTool implements AgentToolInterface
{
    public function definition(): AgentTool
    {
        return new AgentTool(
            'alpha_list_items',
            'Alpha items',
            'Lists alpha\'s items.',
            (new InputSchema())->enum('fail', ['agent', 'server'], 'Fail the way asked, for the tests.')->period()->limit(),
            'alpha',
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        match ($arguments->string('fail')) {
            'agent' => throw new AgentToolFailure('No such item: alpha keeps them 7 days.'),
            'server' => throw new \RuntimeException('The database is gone, password=secret'),
            default => null,
        };
        $period = $arguments->period();
        $rows = [];
        for ($i = 1; $i <= min(3, $arguments->limit()); ++$i) {
            $rows[] = [Markdown::reference('alpha:item:'.$i), Markdown::link('Item '.$i, $context->absolute('/alpha/items/'.$i))];
        }

        return new AgentToolResult(\sprintf("%d items in %s for %s.\n\n%s", \count($rows), $period->describe(), $context->user, Markdown::table(['Reference', 'Item'], $rows)), ['count' => \count($rows)]);
    }
}

/**
 * Another product's tool, which a user without beta access never sees.
 */
final class BetaSecretTool implements AgentToolInterface
{
    public function definition(): AgentTool
    {
        return new AgentTool('beta_get_secret', 'Beta secret', 'Reads beta.', product: 'beta');
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        return new AgentToolResult('beta');
    }
}
