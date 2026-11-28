<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\History;

use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;

/**
 * One cell of the strip: a day of the application time zone and the worst status recorded that day, null when nothing was recorded.
 */
final readonly class HistoryDay
{
    public function __construct(
        public \DateTimeImmutable $date,
        public ?HealthStatus $status,
    ) {
    }
}
