<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Tool;

use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;
use Switchyard\Kit\Search\SuiteSearch;

/**
 * switchyard_search: the suite search (Ctrl K) for agents.
 *
 * @internal
 */
final readonly class SearchTool implements AgentToolInterface
{
    public function __construct(private SuiteSearch $search)
    {
    }

    public function definition(): AgentTool
    {
        return new AgentTool(
            'switchyard_search',
            'Suite search',
            'Finds objects by name or id across the products the user can open: workflows and runs, endpoints and API keys, jobs, partners, users… the same search as Ctrl K in the back office. Returns labels and the URL of each screen. Use it when you know a name ("stock sync", "parcelway") but not where it lives.',
            (new InputSchema())->string('query', 'What to look for: a name, a code, an id. Two characters at least.', required: true),
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $answer = $this->search->search($arguments->requiredString('query'));

        $rows = [];
        $data = [];
        foreach ($answer->groups as $product => $types) {
            if (!$context->canOpen($product) && 'switchyard' !== $product) {
                continue;
            }
            foreach ($types as $type => $results) {
                foreach ($results as $result) {
                    $url = $context->absolute($result->url);
                    $rows[] = [Markdown::cell($product), Markdown::cell($type), Markdown::link($result->label, $url), Markdown::cell($result->secondary), $result->tone->value ?? ''];
                    $data[] = ['product' => $product, 'type' => $type, 'label' => $result->label, 'secondary' => $result->secondary, 'tone' => $result->tone?->value, 'url' => $url];
                }
            }
        }

        $text = [] === $rows ? \sprintf('Nothing found for "%s".', Markdown::cell($answer->query)) : \sprintf("%d results for \"%s\".\n\n%s", \count($rows), Markdown::cell($answer->query), Markdown::table(['Product', 'Type', 'Result', 'Detail', 'Tone'], $rows));
        if ([] !== $answer->late || [] !== $answer->failed) {
            $text .= "\n\nPartial answer: no results from ".implode(', ', [...$answer->late, ...$answer->failed]).' (too slow or failed).';
        }

        return new AgentToolResult($text, ['results' => $data, 'partial' => [...$answer->late, ...$answer->failed]]);
    }
}
