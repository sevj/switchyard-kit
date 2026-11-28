<?php

declare(strict_types=1);

namespace Switchyard\Kit\Health;

use Switchyard\Kit\Navigation\Tone;

/**
 * How a health check stands, from best to worst (suite.md 3.4).
 */
enum HealthStatus: string
{
    case Ok = 'ok';
    case Info = 'info';
    case Warning = 'warning';
    case Critical = 'critical';

    /**
     * 0 for ok up to 3 for critical: sorts checks worst first.
     */
    public function severity(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Info => 1,
            self::Warning => 2,
            self::Critical => 3,
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Ok => Tone::Ok,
            self::Info => Tone::Info,
            self::Warning => Tone::Warning,
            self::Critical => Tone::Bad,
        };
    }

    /**
     * @param iterable<self> $statuses
     */
    public static function worst(iterable $statuses): self
    {
        $worst = self::Ok;

        foreach ($statuses as $status) {
            if ($status->severity() > $worst->severity()) {
                $worst = $status;
            }
        }

        return $worst;
    }
}
