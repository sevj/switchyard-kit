<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

/**
 * What an agent sees of a tool before calling it.
 */
final readonly class AgentTool
{
    /**
     * @param string      $name        "<product>_<verb>_<noun>", snake case: "fluxx_list_runs"
     * @param string      $title       a few words for a person: "Fluxx runs"
     * @param string      $description in English, for an agent choosing between tools: what it answers, when to use
     *                                 it rather than another tool, what it never returns
     * @param string|null $product     the product whose access the tool needs (ProductInterface::id()); null for a tool
     *                                 of the suite itself, which filters what it reads on its own
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $description,
        public InputSchema $input = new InputSchema(),
        public ?string $product = null,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)+$/', $name)) {
            throw new \InvalidArgumentException(\sprintf('A tool name is "<product>_<verb>_<noun>" in snake case, "%s" given.', $name));
        }
        if (null !== $product && !str_starts_with($name, $product.'_')) {
            throw new \InvalidArgumentException(\sprintf('The tool "%s" of %s starts with "%s_".', $name, $product, $product));
        }
    }
}
