<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\History;

use Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;

/**
 * Folds the records into one cell per day: the 30 last days, today included, in the time zone of the given date, each
 * with the worst status of the day (critical, then warning, then unknown, then ok).
 */
final class HistoryBuilder
{
    public const DAYS = 30;

    private const DAY_KEY = 'Y-m-d';

    public function windowStart(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTime(0, 0)->modify(sprintf('-%d days', self::DAYS - 1));
    }

    /**
     * @param list<HealthRecord> $records
     */
    public function build(array $records, \DateTimeImmutable $now): HistoryByCheck
    {
        $worst = $this->worstStatusByDay($records, $now->getTimezone());
        $dates = $this->dates($now);
        $byIdentifier = [];
        foreach ($worst as $identifier => $statuses) {
            $byIdentifier[$identifier] = array_map(static fn (\DateTimeImmutable $date): HistoryDay => new HistoryDay($date, $statuses[$date->format(self::DAY_KEY)] ?? null), $dates);
        }

        return new HistoryByCheck($byIdentifier, array_map(static fn (\DateTimeImmutable $date): HistoryDay => new HistoryDay($date, null), $dates));
    }

    /**
     * @param list<HealthRecord> $records
     *
     * @return array<string, array<string, HealthStatus>> by identifier, then by day
     */
    private function worstStatusByDay(array $records, \DateTimeZone $zone): array
    {
        $worst = [];
        foreach ($records as $record) {
            $status = HealthStatus::tryFrom($record->status());
            if (null === $status) {
                continue;
            }
            $day = $record->recordedAt()->setTimezone($zone)->format(self::DAY_KEY);
            $known = $worst[$record->identifier()][$day] ?? null;
            if (null === $known || $status->severity() > $known->severity()) {
                $worst[$record->identifier()][$day] = $status;
            }
        }

        return $worst;
    }

    /**
     * @return list<\DateTimeImmutable> the 30 days, the oldest first, each at midnight
     */
    private function dates(\DateTimeImmutable $now): array
    {
        $start = $this->windowStart($now);

        return array_map(static fn (int $offset): \DateTimeImmutable => $start->modify(sprintf('+%d days', $offset)), range(0, self::DAYS - 1));
    }
}
