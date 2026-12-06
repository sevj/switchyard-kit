<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp\Tool;

use Psr\Log\LoggerInterface;
use Switchyard\Kit\Attention\AttentionProviderInterface;
use Switchyard\Kit\Health\HealthReport;
use Switchyard\Kit\Mcp\AgentTool;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Mcp\AgentToolResult;
use Switchyard\Kit\Mcp\Markdown;
use Switchyard\Kit\Suite\SuiteProducts;
use Switchyard\Kit\Summary\ProductSummaryProviderInterface;

/**
 * switchyard_overview: where an agent starts. The products the user can open, each with its version, state, health
 * and what needs attention.
 *
 * @internal
 */
final readonly class OverviewTool implements AgentToolInterface
{
    /**
     * @param iterable<ProductSummaryProviderInterface> $summaries
     * @param iterable<AttentionProviderInterface>      $attention
     */
    public function __construct(
        private SuiteProducts $products,
        private HealthReport $health,
        private iterable $summaries,
        private iterable $attention,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function definition(): AgentTool
    {
        return new AgentTool(
            'switchyard_overview',
            'Suite overview',
            'Start here. Lists the Switchyard products installed in this application that the user can open, with each one\'s version, current state, health and what needs attention now (failed runs, open alerts, breaking changes…), and the suite\'s overall health. Use switchyard_get_health for the detail of the checks.',
        );
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        $attention = $this->attentionByProduct($context);
        $summaries = $this->summariesByProduct($context);
        $checks = $this->health->byProduct();

        $rows = [];
        $data = [];
        foreach ($this->products->openable() as $id => $product) {
            if (!$context->canOpen($id)) {
                continue;
            }
            $status = $this->health->status($id);
            $needs = $attention[$id] ?? [];
            $figures = $summaries[$id] ?? [];
            $rows[] = [
                Markdown::link($product->name(), $context->absolute($this->products->home($product))),
                Markdown::cell($product->version()),
                isset($checks[$id]) ? $status->value : '-',
                Markdown::cell($product->tagline() ?? ''),
                Markdown::cell(implode(' · ', [...$needs, ...$figures])),
            ];
            $data[] = [
                'id' => $id,
                'name' => $product->name(),
                'version' => $product->version(),
                'health' => isset($checks[$id]) ? $status->value : null,
                'state' => $product->tagline(),
                'attention' => $needs,
                'figures' => $figures,
                'url' => $context->absolute($this->products->home($product)),
            ];
        }

        $suite = $this->health->status();
        $text = [] === $rows
            ? 'The user can open no Switchyard product in this application.'
            : \sprintf("%d products · suite health: %s.\n\n%s", \count($rows), $suite->value, Markdown::table(['Product', 'Version', 'Health', 'State', 'Needs attention · figures'], $rows));

        return new AgentToolResult($text, ['health' => $suite->value, 'products' => $data]);
    }

    /**
     * @return array<string, list<string>>
     */
    private function attentionByProduct(AgentToolContext $context): array
    {
        $items = [];
        foreach ($this->attention as $provider) {
            $product = $provider->product();
            if (!$context->canOpen($product)) {
                continue;
            }
            try {
                foreach ($provider->attention() as $item) {
                    if ($item->count > 0) {
                        $items[$product][] = $item->label;
                    }
                }
            } catch (\Throwable $exception) {
                $this->logger?->error('The attention of {product} failed for an agent: {message}', ['product' => $product, 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        return $items;
    }

    /**
     * @return array<string, list<string>>
     */
    private function summariesByProduct(AgentToolContext $context): array
    {
        $figures = [];
        foreach ($this->summaries as $provider) {
            $product = $provider->product();
            if (!$context->canOpen($product) || $context->expired()) {
                continue;
            }
            try {
                foreach (\array_slice($provider->summary()->figures, 0, 3) as $figure) {
                    $figures[$product][] = $figure->label.' '.$figure->value;
                }
            } catch (\Throwable $exception) {
                $this->logger?->error('The summary of {product} failed for an agent: {message}', ['product' => $product, 'message' => $exception->getMessage(), 'exception' => $exception]);
            }
        }

        return $figures;
    }
}
