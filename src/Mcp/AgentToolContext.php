<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

/**
 * Who a call is for and how long it may take. The kit checked the user may open the tool's product: a tool for the
 * whole suite asks canOpen() for each product it reads.
 */
final readonly class AgentToolContext
{
    /**
     * @param string                   $user     the user the agent acts for, their identifier (an email)
     * @param float                    $deadline when the call's budget runs out, in seconds on the hrtime clock
     * @param \Closure(string): bool   $canOpen  whether the user may open a product, by id
     * @param \Closure(string): string $absolute turns a URL of the application into an absolute one
     *
     * @internal the kit builds the context of each call; tests build it through AgentToolContext::for()
     */
    public function __construct(
        public string $user,
        public \DateTimeImmutable $now,
        public float $deadline,
        private \Closure $canOpen,
        private \Closure $absolute,
    ) {
    }

    /**
     * @param list<string>|null $products the products the user may open; all when null
     */
    public static function for(string $user = 'test@example.com', ?array $products = null, int $budgetMs = 2000, string $baseUrl = 'http://localhost'): self
    {
        return new self(
            $user,
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            self::clock() + $budgetMs / 1000,
            static fn (string $product): bool => null === $products || \in_array($product, $products, true),
            static fn (string $url): string => str_starts_with($url, '/') ? rtrim($baseUrl, '/').$url : $url,
        );
    }

    public function canOpen(string $product): bool
    {
        return ($this->canOpen)($product);
    }

    /**
     * "/switchyard/fluxx/runs/12" → "https://app.example.com/switchyard/fluxx/runs/12": answers give links a person can
     * open, wherever the agent runs.
     */
    public function absolute(?string $url): ?string
    {
        return null === $url || '' === $url ? null : ($this->absolute)($url);
    }

    /**
     * Whether the call's budget is spent: a tool reading several sources checks it between them, and says its answer
     * is partial when it stops early.
     */
    public function expired(): bool
    {
        return self::clock() >= $this->deadline;
    }

    public static function clock(): float
    {
        return hrtime(true) / 1e9;
    }
}
