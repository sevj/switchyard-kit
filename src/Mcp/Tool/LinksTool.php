<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Tool;

use Switchyard\Kit\Link\LinkRegistry;
use Switchyard\Kit\Link\TrackedLink;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;

/**
 * switchyard_list_links: the yard plan as data.
 *
 * @internal
 */
final readonly class LinksTool implements AgentToolInterface
{
    public function __construct(private LinkRegistry $links)
    {
    }

    public function definition(): AgentTool
    {
        return new AgentTool(
            'switchyard_list_links',
            'Links between apps',
            'The exchanges the application\'s code declares between its products, partners and own systems (a partner delivers to a source, a source starts a workflow, a job schedules it, a workflow calls a partner…), with what went through each in the period: flowing, quiet, blocked (the last exchange failed) or undeclared (seen but not declared). The yard plan of the back office, as data. Filter by an end ("partner:parcelway", "product:fluxx") or keep only the problems.',
            (new InputSchema())
                ->string('end', 'Only the links with this end: "partner:<key>", "system:<key>", "product:<id>" or an object reference.')
                ->boolean('problems_only', 'Only the blocked and undeclared links. Default false.')
                ->period(),
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $period = $arguments->period();
        $end = $arguments->string('end');
        $problems = $arguments->boolean('problems_only');

        $tracked = array_filter(
            $this->links->tracked($period->from),
            fn (TrackedLink $link): bool => $this->visible($link, $context)
                && (!$problems || $link->state->problem())
                && (null === $end || (string) $link->link->from === $end || (string) $link->link->to === $end
                    || ('product:' === substr($end, 0, 8) && \in_array(substr($end, 8), [$link->link->from->owner(), $link->link->to->owner()], true))),
        );
        usort($tracked, static fn (TrackedLink $a, TrackedLink $b): int => [$b->state->severity(), $a->key()] <=> [$a->state->severity(), $b->key()]);

        $rows = [];
        $data = [];
        foreach ($tracked as $link) {
            $activity = $link->activity;
            $rows[] = [
                Markdown::reference($link->link->from),
                $link->link->kind->value,
                Markdown::reference($link->link->to),
                $link->state->value,
                null === $activity ? '0' : $activity->count.($activity->failed > 0 ? ' ('.$activity->failed.' failed)' : ''),
                $activity?->lastAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i') ?? '',
                Markdown::cell($link->link->label),
            ];
            $data[] = [
                'from' => (string) $link->link->from,
                'kind' => $link->link->kind->value,
                'to' => (string) $link->link->to,
                'state' => $link->state->value,
                'declared_by' => $link->declared ? $link->link->declaredBy : null,
                'count' => $activity->count ?? 0,
                'failed' => $activity->failed ?? 0,
                'last_at' => $activity?->lastAt?->format(\DATE_ATOM),
                'last_failed_at' => $activity?->lastFailedAt?->format(\DATE_ATOM),
            ];
        }

        $text = [] === $rows
            ? 'No link matches.'
            : \sprintf("%d links, activity over %s, problems first.\n\n%s", \count($rows), $period->describe(), Markdown::table(['From', 'Kind', 'To', 'State', 'Exchanges', 'Last (UTC)', 'Note'], $rows));

        return new AgentToolResult($text, ['links' => $data]);
    }

    /**
     * A link shows when the user can open the products at both of its ends; partners and systems belong to no product.
     */
    private function visible(TrackedLink $link, AgentToolContext $context): bool
    {
        foreach ([$link->link->from->owner(), $link->link->to->owner()] as $product) {
            if (null !== $product && !$context->canOpen($product)) {
                return false;
            }
        }

        return true;
    }
}
