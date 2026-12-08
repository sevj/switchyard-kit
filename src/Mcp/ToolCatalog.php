<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

use Switchyard\Kit\Suite\SuiteProducts;

/**
 * The tools the current user may call: the suite's own, and those of each product they can open, among the products
 * the host offers to agents (switchyard.mcp.products).
 *
 * @internal
 */
final class ToolCatalog
{
    /** @var array<string, AgentToolInterface>|null */
    private ?array $tools = null;

    /**
     * @param iterable<AgentToolInterface> $providers services tagged switchyard.agent_tool
     * @param list<string>|null            $offered   the products whose tools are offered; every installed one when null
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly SuiteProducts $products,
        private readonly ?array $offered = null,
    ) {
    }

    /**
     * @return array<string, AgentToolInterface> by tool name, the suite's first, then in the products' order
     */
    public function available(): array
    {
        $available = [];
        foreach ($this->all() as $name => $tool) {
            if ($this->allowed($tool->definition())) {
                $available[$name] = $tool;
            }
        }

        return $available;
    }

    public function find(string $name): ?AgentToolInterface
    {
        $tool = $this->all()[$name] ?? null;

        return null !== $tool && $this->allowed($tool->definition()) ? $tool : null;
    }

    public function canOpen(string $product): bool
    {
        return $this->isOffered($product) && $this->products->canOpen($product);
    }

    private function allowed(AgentTool $tool): bool
    {
        return null === $tool->product || $this->canOpen($tool->product);
    }

    private function isOffered(string $product): bool
    {
        return null === $this->offered || \in_array($product, $this->offered, true);
    }

    /**
     * @return array<string, AgentToolInterface>
     */
    private function all(): array
    {
        if (null !== $this->tools) {
            return $this->tools;
        }
        $order = array_keys($this->products->all());
        $tools = [];
        foreach ($this->providers as $tool) {
            $definition = $tool->definition();
            if (isset($tools[$definition->name])) {
                throw new \LogicException(\sprintf('Two services declare the agent tool "%s": %s and %s.', $definition->name, $tools[$definition->name]::class, $tool::class));
            }
            $tools[$definition->name] = $tool;
        }
        // The suite's tools first, then each product's in the suite's order: agents read the list top down. The sort is
        // stable: within a product, its tools keep the order it registers them in (switchyard_overview first).
        uasort($tools, static function (AgentToolInterface $a, AgentToolInterface $b) use ($order): int {
            $rank = static function (AgentToolInterface $tool) use ($order): int {
                $product = $tool->definition()->product;
                $position = null === $product ? -1 : array_search($product, $order, true);

                return false === $position ? \count($order) : $position;
            };

            return $rank($a) <=> $rank($b);
        });

        return $this->tools = $tools;
    }
}
