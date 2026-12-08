<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

use Switchyard\Contracts\Reference\ObjectReference;

/**
 * The arguments of one call, already checked against the tool's InputSchema: typed getters, with the schema's
 * defaults, so no tool parses a period or a reference by hand.
 */
final readonly class AgentToolArguments
{
    /**
     * @param array<string, mixed> $values
     *
     * @internal the kit builds the arguments of each call; tests build them through AgentToolArguments::of()
     */
    public function __construct(
        private array $values,
        private InputSchema $schema,
        private \DateTimeImmutable $now,
    ) {
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function of(array $values, InputSchema $schema = new InputSchema(), ?\DateTimeImmutable $now = null): self
    {
        return new self($values, $schema, $now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }

    public function has(string $name): bool
    {
        return null !== $this->value($name);
    }

    public function string(string $name): ?string
    {
        $value = $this->value($name);
        if (null === $value) {
            return null;
        }
        if (!\is_scalar($value)) {
            throw new AgentToolFailure(\sprintf('The argument "%s" is a string.', $name));
        }
        $value = trim((string) $value);

        return '' === $value ? null : $value;
    }

    public function requiredString(string $name): string
    {
        return $this->string($name) ?? throw new AgentToolFailure(\sprintf('The argument "%s" is required.', $name));
    }

    public function integer(string $name, int $default = 0): int
    {
        $value = $this->value($name);
        if (null === $value) {
            return $default;
        }
        if (\is_int($value) || (\is_string($value) && 1 === preg_match('/^-?\d+$/', $value))) {
            return (int) $value;
        }

        throw new AgentToolFailure(\sprintf('The argument "%s" is an integer.', $name));
    }

    public function boolean(string $name, bool $default = false): bool
    {
        $value = $this->value($name);

        return null === $value ? $default : true === $value || 'true' === $value || 1 === $value;
    }

    /**
     * The window of InputSchema::period(), "24h" back from now unless the agent gave another.
     */
    public function period(): Period
    {
        return Period::parse($this->string('period') ?? Period::DEFAULT, $this->now);
    }

    /**
     * The row count of InputSchema::limit(), between 1 and InputSchema::MAX_LIMIT.
     */
    public function limit(): int
    {
        return max(1, min(InputSchema::MAX_LIMIT, $this->integer('limit', InputSchema::DEFAULT_LIMIT)));
    }

    public function cursor(): ?string
    {
        return $this->string('cursor');
    }

    /**
     * @throws AgentToolFailure when the argument is missing or is not "product:type:id"
     */
    public function reference(string $name = 'reference'): ObjectReference
    {
        $value = $this->requiredString($name);
        try {
            return ObjectReference::fromString($value);
        } catch (\InvalidArgumentException $exception) {
            throw new AgentToolFailure($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @return array<string, mixed> the arguments as given, defaults left out: for the call log
     */
    public function all(): array
    {
        return $this->values;
    }

    private function value(string $name): mixed
    {
        return $this->values[$name] ?? $this->schema->property($name)['default'] ?? null;
    }
}
