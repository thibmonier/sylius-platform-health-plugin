<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Unit\History;

use PHPUnit\Framework\TestCase;
use Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;
use Tmonier\SyliusPlatformHealthPlugin\History\HistoryBuilder;
use Tmonier\SyliusPlatformHealthPlugin\History\HistoryDay;

/**
 * The strip of one check: 30 cells, J-29 to J, in the time zone of the application, the worst status of each day.
 */
final class HistoryBuilderTest extends TestCase
{
    private const NOW = '2026-11-28 12:00:00';

    private const ZONE = 'Europe/Paris';

    public function testAFirstRecordGivesTwentyNineCellsWithoutRecordAndTheCurrentDay(): void
    {
        $days = $this->days('shop.a', [$this->record('shop.a', 'ok', '2026-11-28 11:00:00')]);

        self::assertCount(30, $days);
        self::assertSame('2026-10-30', $days[0]->date->format('Y-m-d'));
        self::assertSame('2026-11-28', $days[29]->date->format('Y-m-d'));
        self::assertSame(HealthStatus::Ok, $days[29]->status);
        self::assertCount(29, array_filter(\array_slice($days, 0, 29), static fn (HistoryDay $day): bool => !$day->status instanceof \Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus));
    }

    public function testAWarningAfterAnOkTheSameDayMakesTheDayWarning(): void
    {
        $days = $this->days('shop.a', [
            $this->record('shop.a', 'ok', '2026-11-28 10:00:00'),
            $this->record('shop.a', 'warning', '2026-11-28 11:00:00'),
        ]);

        self::assertSame(HealthStatus::Warning, $days[29]->status);
    }

    public function testUnknownAndOkTheSameDayMakeTheDayUnknown(): void
    {
        $days = $this->days('shop.a', [
            $this->record('shop.a', 'unknown', '2026-11-28 09:00:00'),
            $this->record('shop.a', 'ok', '2026-11-28 10:00:00'),
        ]);

        self::assertSame(HealthStatus::Unknown, $days[29]->status);
    }

    public function testCriticalAndWarningTheSameDayMakeTheDayCritical(): void
    {
        $days = $this->days('shop.a', [
            $this->record('shop.a', 'critical', '2026-11-28 08:00:00'),
            $this->record('shop.a', 'warning', '2026-11-28 09:00:00'),
        ]);

        self::assertSame(HealthStatus::Critical, $days[29]->status);
    }

    public function testTheRecordOfThirtyDaysAgoIsOutsideTheStripWhileTheOneOf29DaysAgoIsIn(): void
    {
        $records = [
            $this->record('shop.a', 'critical', '2026-10-29 12:00:00'),
            $this->record('shop.a', 'warning', '2026-10-30 08:00:00'),
        ];
        $days = $this->days('shop.a', $records);

        self::assertSame(HealthStatus::Warning, $days[0]->status);
        self::assertCount(1, array_filter($days, static fn (HistoryDay $day): bool => $day->status instanceof \Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus));
        self::assertSame('2026-10-30 00:00', (new HistoryBuilder())->windowStart($this->now())->format('Y-m-d H:i'));
    }

    public function testADayIsCutInTheTimeZoneOfTheApplicationNotInUtc(): void
    {
        // 23:30 UTC on the 27th is 00:30 on the 28th in Paris.
        $days = $this->days('shop.a', [$this->record('shop.a', 'warning', '2026-11-27 23:30:00')]);

        self::assertNull($days[28]->status);
        self::assertSame(HealthStatus::Warning, $days[29]->status);
    }

    public function testACheckWithoutAnyRecordGetsThirtyCellsWithoutRecord(): void
    {
        $days = $this->days('shop.never', [$this->record('shop.a', 'critical', '2026-11-28 08:00:00')]);

        self::assertCount(30, $days);
        self::assertCount(0, array_filter($days, static fn (HistoryDay $day): bool => $day->status instanceof \Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus));
    }

    public function testAStatusThatIsNotOneOfTheFourIsLeftOut(): void
    {
        $days = $this->days('shop.a', [
            $this->record('shop.a', 'bogus', '2026-11-28 08:00:00'),
            $this->record('shop.a', 'ok', '2026-11-28 09:00:00'),
        ]);

        self::assertSame(HealthStatus::Ok, $days[29]->status);
    }

    /**
     * @param list<HealthRecord> $records
     *
     * @return list<HistoryDay>
     */
    private function days(string $identifier, array $records): array
    {
        return (new HistoryBuilder())->build($records, $this->now())->of($identifier);
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::NOW, new \DateTimeZone(self::ZONE));
    }

    private function record(string $identifier, string $status, string $utcDate): HealthRecord
    {
        return new HealthRecord($identifier, 'shop', $status, new \DateTimeImmutable($utcDate, new \DateTimeZone('UTC')));
    }
}
