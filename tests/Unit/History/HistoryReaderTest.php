<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Unit\History;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\FakeRecordStore;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\RecordingLogger;
use Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;
use Tmonier\SyliusPlatformHealthPlugin\History\HistoryBuilder;
use Tmonier\SyliusPlatformHealthPlugin\History\HistoryReader;

final class HistoryReaderTest extends TestCase
{
    public function testItReadsTheRecordsOfTheWindowIntoTheStripOfEachCheck(): void
    {
        $store = new FakeRecordStore();
        $store->rows = [
            new HealthRecord('shop.a', 'shop', 'critical', new \DateTimeImmutable('2026-11-28 08:00:00', new \DateTimeZone('UTC'))),
            new HealthRecord('shop.a', 'shop', 'ok', new \DateTimeImmutable('2026-10-01 08:00:00', new \DateTimeZone('UTC'))),
        ];

        $history = (new HistoryReader($store, new HistoryBuilder(), new MockClock('2026-11-28 12:00:00', 'Europe/Paris'), new RecordingLogger()))->read();

        self::assertNotNull($history);
        $days = $history->of('shop.a');
        self::assertCount(30, $days);
        self::assertSame(HealthStatus::Critical, $days[29]->status);
        self::assertCount(1, array_filter($days, static fn (\Tmonier\SyliusPlatformHealthPlugin\History\HistoryDay $day): bool => $day->status instanceof \Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus));
    }

    public function testAHistoryThatCannotBeReadIsLoggedAndGivesNothingToShow(): void
    {
        $logger = new RecordingLogger();

        $history = (new HistoryReader(new FakeRecordStore(unreachable: true), new HistoryBuilder(), new MockClock('2026-11-28 12:00:00', 'UTC'), $logger))->read();

        self::assertNull($history);
        self::assertCount(1, $logger->loggedExceptions());
    }
}
