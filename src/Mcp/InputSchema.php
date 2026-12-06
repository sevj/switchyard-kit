<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

/**
 * The arguments of a tool, as the JSON Schema object agents read: built from the suite's argument kinds, so every
 * tool names a period, a limit or a reference the same way.
 *
 *     (new InputSchema())
 *         ->string('workflow', 'The workflow code, as fluxx_list_workflows gives it.')
 *         ->enum('status', ['failed', 'running', 'succeeded'], 'Only the runs in this state.')
 *         ->period()
 *         ->limit()
 */
final readonly class InputSchema
{
    public const int DEFAULT_LIMIT = 20;
    public const int MAX_LIMIT = 100;

    /**
     * @param array<string, array<string, mixed>> $properties
     * @param list<string>                        $required
     */
    public function __construct(
        private array $properties = [],
        private array $required = [],
    ) {
    }

    public function string(string $name, string $description, bool $required = false): self
    {
        return $this->with($name, ['type' => 'string', 'minLength' => 1, 'description' => $description], $required);
    }

    public function integer(string $name, string $description, ?int $minimum = null, ?int $maximum = null, bool $required = false): self
    {
        $property = ['type' => 'integer', 'description' => $description];
        if (null !== $minimum) {
            $property['minimum'] = $minimum;
        }
        if (null !== $maximum) {
            $property['maximum'] = $maximum;
        }

        return $this->with($name, $property, $required);
    }

    public function boolean(string $name, string $description): self
    {
        return $this->with($name, ['type' => 'boolean', 'description' => $description], false);
    }

    /**
     * @param non-empty-list<string> $values
     */
    public function enum(string $name, array $values, string $description, bool $required = false): self
    {
        return $this->with($name, ['type' => 'string', 'enum' => $values, 'description' => $description], $required);
    }

    /**
     * An object of the suite, named by its reference: "fluxx:run:01JD…".
     */
    public function reference(string $name = 'reference', string $description = 'The object\'s reference, "product:type:id", as another tool gave it: "fluxx:run:01JDZ4K7".', bool $required = true): self
    {
        return $this->with($name, ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*:[a-z][a-z0-9_]*:.+$', 'description' => $description], $required);
    }

    /**
     * The window a list covers, read by AgentToolArguments::period().
     */
    public function period(string $default = Period::DEFAULT): self
    {
        return $this->with('period', [
            'type' => 'string',
            'description' => \sprintf('The time window: "1h", "24h", "7d", "30d" (up to %d days back), or an ISO 8601 interval "2026-12-01T00:00:00Z/2026-12-02T00:00:00Z". Default "%s".', Period::MAX_DAYS, $default),
            'default' => $default,
        ], false);
    }

    /**
     * How many rows a list returns, read by AgentToolArguments::limit().
     */
    public function limit(int $default = self::DEFAULT_LIMIT): self
    {
        return $this->with('limit', [
            'type' => 'integer',
            'minimum' => 1,
            'maximum' => self::MAX_LIMIT,
            'default' => $default,
            'description' => \sprintf('How many rows to return, %d by default, %d at most.', $default, self::MAX_LIMIT),
        ], false);
    }

    /**
     * Where a list goes on, read by AgentToolArguments::cursor(): the next_cursor of the previous answer.
     */
    public function cursor(): self
    {
        return $this->with('cursor', ['type' => 'string', 'description' => 'The next_cursor of the previous answer, to read the rows after it.'], false);
    }

    /**
     * @return array{type: 'object', properties: array<string, array<string, mixed>>|\stdClass, required?: list<string>, additionalProperties: false}
     */
    public function toArray(): array
    {
        $schema = ['type' => 'object', 'properties' => [] === $this->properties ? new \stdClass() : $this->properties];
        if ([] !== $this->required) {
            $schema['required'] = $this->required;
        }
        $schema['additionalProperties'] = false;

        return $schema;
    }

    /**
     * @return array<string, mixed>|null the declared default of an argument
     */
    public function property(string $name): ?array
    {
        return $this->properties[$name] ?? null;
    }

    /**
     * @param array<string, mixed> $property
     */
    private function with(string $name, array $property, bool $required): self
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException(\sprintf('An argument name is snake case, "%s" given.', $name));
        }
        if (isset($this->properties[$name])) {
            throw new \InvalidArgumentException(\sprintf('The argument "%s" is declared twice.', $name));
        }

        return new self([...$this->properties, $name => $property], $required ? [...$this->required, $name] : $this->required);
    }
}
