<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Tool;

use Switchyard\Kit\Activity\ActivityFeed;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolFailure;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;

/**
 * switchyard_list_activity: the suite's activity page for agents, newest first.
 *
 * @internal
 */
final readonly class ActivityTool implements AgentToolInterface
{
    public function __construct(private ActivityFeed $feed)
    {
    }

    public function definition(): AgentTool
    {
        return new AgentTool(
            'switchyard_list_activity',
            'Suite activity',
            'What happened in the application, newest first, across the products the user can open: runs started and failed, API calls, jobs, sends, alerts… each line with what it caused in the other products. Filter by product, or keep only what went wrong. Use it to see what happened around a time; use the products\' own tools for long lists of one kind.',
            (new InputSchema())
                ->string('product', 'Only this product\'s activity, by id ("fluxx").')
                ->boolean('problems_only', 'Only the lines in warning or error. Default false.')
                ->period()
                ->limit()
                ->cursor(),
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $product = $arguments->string('product');
        if (null !== $product && !$context->canOpen($product)) {
            throw new AgentToolFailure(\sprintf('The user cannot open %s, or it is not installed.', $product));
        }
        $period = $arguments->period();
        $cursor = $arguments->cursor();
        if (null !== $cursor && 1 !== preg_match('/^\d{9,11}$/', $cursor)) {
            throw new AgentToolFailure('This cursor was not given by switchyard_list_activity.');
        }
        // A product without paging only gives its newest lines: ask "before" only for a window that ends in the past.
        $before = match (true) {
            null !== $cursor => new \DateTimeImmutable('@'.$cursor),
            $period->to < $context->now->modify('-1 minute') => $period->to->modify('+1 second'),
            default => null,
        };
        $page = $this->feed->page($before, $product, $arguments->boolean('problems_only'), $arguments->limit());

        $rows = [];
        $data = [];
        $reachedStart = false;
        foreach ($page['rows'] as $row) {
            $entry = $row->entry;
            if ($entry->at < $period->from) {
                $reachedStart = true;
                break;
            }
            if (!$context->canOpen($row->product)) {
                continue;
            }
            $url = $context->absolute($entry->url);
            $facts = array_map(static fn (array $fact): string => $fact['product'].' '.$fact['text'], $row->facts);
            $rows[] = [
                $entry->at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                Markdown::cell($row->product),
                $entry->tone->value ?? 'neutral',
                Markdown::link($entry->text, $url),
                null === $entry->subject ? '' : Markdown::reference($entry->subject),
                Markdown::cell(implode(' · ', $facts)),
            ];
            $data[] = [
                'at' => $entry->at->format(\DATE_ATOM),
                'product' => $row->product,
                'tone' => $entry->tone?->value,
                'text' => $entry->text,
                'actor' => $entry->actor,
                'reference' => null === $entry->subject ? null : (string) $entry->subject,
                'caused_by' => null === $entry->causedBy ? null : (string) $entry->causedBy,
                'caused' => $facts,
                'url' => $url,
            ];
        }

        $next = !$reachedStart && null !== $page['next'] && $page['next'] > $period->from ? (string) $page['next']->getTimestamp() : null;
        $text = [] === $rows
            ? \sprintf('No activity in %s.', $period->describe())
            : \sprintf("%d lines in %s, newest first.\n\n%s", \count($rows), $period->describe(), Markdown::table(['At (UTC)', 'Product', 'Tone', 'What', 'Reference', 'Caused'], $rows));
        if (null !== $next) {
            $text .= "\n\nMore: call again with cursor \"".$next.'".';
        }

        return new AgentToolResult($text, ['lines' => $data, 'next_cursor' => $next]);
    }
}
