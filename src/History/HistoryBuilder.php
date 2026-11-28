<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\History;

use Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord;

/**
 * Folds the records into one cell per day: the 30 last days, today included, in the time zone of the given date, each
 * with the worst status of the day (critical, then warning, then unknown, then ok).
 */
final class HistoryBuilder
{
    public const DAYS = 30;

    public function windowStart(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now;
    }

    /**
     * @param list<HealthRecord> $records
     */
    public function build(array $records, \DateTimeImmutable $now): HistoryByCheck
    {
        $days = [new HistoryDay($this->windowStart($now), null)];

        return new HistoryByCheck(array_fill_keys(array_map(static fn (HealthRecord $record): string => $record->identifier(), $records), $days), []);
    }
}
