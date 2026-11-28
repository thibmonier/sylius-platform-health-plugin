<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Health;

enum HealthStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Critical = 'critical';
    case Unknown = 'unknown';

    /**
     * The order in which statuses are worse than each other: critical, then warning, then unknown, then ok.
     */
    public function severity(): int
    {
        return match ($this) {
            self::Critical => 3,
            self::Warning => 2,
            self::Unknown => 1,
            self::Ok => 0,
        };
    }
}
