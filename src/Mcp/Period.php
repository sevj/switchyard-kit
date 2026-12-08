<?php

declare(strict_types=1);

namespace Switchyard\Kit\Mcp;

/**
 * The time window of a list: "24h" back from now, or an interval given in full.
 */
final readonly class Period
{
    public const string DEFAULT = '24h';
    public const int MAX_DAYS = 90;

    public function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $to,
        /** As the agent wrote it, for the answer's summary: "24h". */
        public string $label,
    ) {
        if ($from >= $to) {
            throw new AgentToolFailure(\sprintf('The period "%s" ends before it starts.', $label));
        }
    }

    /**
     * @throws AgentToolFailure when $period is neither a duration such as "24h" nor an ISO 8601 interval
     */
    public static function parse(string $period, \DateTimeImmutable $now): self
    {
        $period = trim($period);
        $utc = new \DateTimeZone('UTC');
        $now = $now->setTimezone($utc);
        $oldest = $now->modify(\sprintf('-%d days', self::MAX_DAYS));

        if (1 === preg_match('/^(\d{1,4})\s*(m|min|h|d)$/i', $period, $match)) {
            $unit = match (strtolower($match[2])) {
                'm', 'min' => 'minutes',
                'h' => 'hours',
                default => 'days',
            };
            $from = $now->modify(\sprintf('-%d %s', (int) $match[1], $unit));

            return new self(max($from, $oldest), $now, $period);
        }

        $parts = explode('/', $period);
        if (2 === \count($parts)) {
            $from = self::date($parts[0], $period);
            $to = self::date($parts[1], $period);

            return new self(max($from->setTimezone($utc), $oldest), min($to->setTimezone($utc), $now), $period);
        }

        throw new AgentToolFailure(\sprintf('"%s" is not a period: give "1h", "24h", "7d", "30d", or an ISO 8601 interval "2026-12-01T00:00:00Z/2026-12-02T00:00:00Z".', $period));
    }

    /**
     * "the last 24h", "2026-12-01 00:00 to 2026-12-02 00:00 UTC".
     */
    public function describe(): string
    {
        if (!str_contains($this->label, '/')) {
            return 'the last '.$this->label;
        }

        return $this->from->format('Y-m-d H:i').' to '.$this->to->format('Y-m-d H:i').' UTC';
    }

    private static function date(string $value, string $period): \DateTimeImmutable
    {
        try {
            return new \DateTimeImmutable(trim($value));
        } catch (\Exception) {
            throw new AgentToolFailure(\sprintf('"%s" in the period "%s" is not a date: give an ISO 8601 date such as 2026-12-01T00:00:00Z.', $value, $period));
        }
    }
}
