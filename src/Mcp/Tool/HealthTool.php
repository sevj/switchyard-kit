<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Tool;

use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Health\HealthStatus;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\InputSchema;
use Switchyard\Kit\Mcp\Markdown;

/**
 * switchyard_get_health: the health checks of the suite and its products, worst first.
 *
 * @internal
 */
final readonly class HealthTool implements AgentToolInterface
{
    public function __construct(private HealthReport $health)
    {
    }

    public function definition(): AgentTool
    {
        return new AgentTool(
            'switchyard_get_health',
            'Suite health',
            'The health checks of the suite and of each product the user can open (workers running, collector up to date, tables installed, links flowing…), worst first, each with its detail and the screen that explains it. Filter by product, or keep only the checks at or above a status.',
            (new InputSchema())
                ->string('product', 'Only this product\'s checks, by id as switchyard_overview gives it ("fluxx"), or "switchyard" for the suite\'s own.')
                ->enum('status', ['ok', 'info', 'warning', 'critical'], 'Only the checks at this status or worse. Default: every check.'),
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $only = $arguments->string('product');
        $floor = HealthStatus::tryFrom($arguments->string('status') ?? 'ok') ?? HealthStatus::Ok;

        $rows = [];
        $data = [];
        foreach ($this->health->byProduct() as $product => $checks) {
            if ((null !== $only && $only !== $product) || (HealthReport::SUITE !== $product && !$context->canOpen($product))) {
                continue;
            }
            foreach ($checks as $check) {
                if ($check->status->severity() < $floor->severity()) {
                    continue;
                }
                $url = $context->absolute($check->url);
                $rows[] = [Markdown::cell($product), $check->status->value, Markdown::link($check->label, $url), Markdown::cell($check->detail)];
                $data[] = ['product' => $product, 'id' => $check->id, 'label' => $check->label, 'status' => $check->status->value, 'detail' => $check->detail, 'url' => $url];
            }
        }

        $worst = HealthStatus::worst(array_map(static fn (array $check): HealthStatus => HealthStatus::from($check['status']), $data));
        $text = [] === $rows
            ? 'No check matches.'
            : \sprintf("%d checks, worst: %s.\n\n%s", \count($rows), $worst->value, Markdown::table(['Product', 'Status', 'Check', 'Detail'], $rows));

        return new AgentToolResult($text, ['worst' => $worst->value, 'checks' => $data]);
    }
}
