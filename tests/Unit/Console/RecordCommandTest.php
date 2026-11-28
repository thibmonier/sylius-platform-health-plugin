<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Unit\Console;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\Translator;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\FakeCheck;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\FakeRecordStore;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\RecordingLogger;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\TranslationCatalogue;
use Tmonier\SyliusPlatformHealthPlugin\Console\RecordCommand;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;

/**
 * tmonier:health:record on probes handed over by the test, a real runner, an in-memory store and a fixed clock.
 */
final class RecordCommandTest extends TestCase
{
    private const NOW = '2026-11-28 10:00:00';

    public function testItWritesOneRowPerCheckAllAtTheDateOfTheRecord(): void
    {
        $store = new FakeRecordStore();

        $exitCode = $this->tester($store, [$this->check('shop.a', HealthStatus::Ok), $this->check('data.b', HealthStatus::Warning)])->execute([]);

        self::assertSame(0, $exitCode);
        self::assertSame(['shop.a:shop:ok', 'data.b:data:warning'], array_map(static fn (\Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord $row): string => $row->identifier() . ':' . $row->category() . ':' . $row->status(), $store->rows));
        foreach ($store->rows as $row) {
            self::assertEquals(new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC')), $row->recordedAt());
        }
    }

    public function testACheckThatThrowsIsRecordedUnknownAndTheCommandKeepsGoingAndExitsZero(): void
    {
        $store = new FakeRecordStore();
        $failing = new FakeCheck('plugins.failing', HealthCategory::Plugins, static fn (): HealthResult => throw new \RuntimeException('boom'));

        $exitCode = $this->tester($store, [$failing, $this->check('shop.a', HealthStatus::Ok)])->execute([]);

        self::assertSame(0, $exitCode);
        self::assertSame(['plugins.failing:unknown', 'shop.a:ok'], array_map(static fn (\Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord $row): string => $row->identifier() . ':' . $row->status(), $store->rows));
    }

    public function testAnUnreachableDatabaseWritesNothingSaysSoAndExitsOne(): void
    {
        $store = new FakeRecordStore(unreachable: true);
        $tester = $this->tester($store, [$this->check('shop.a', HealthStatus::Ok)]);

        $exitCode = $tester->execute([], ['capture_stderr_separately' => true]);

        self::assertSame(1, $exitCode);
        self::assertSame([], $store->rows);
        self::assertStringContainsString('relevé', $tester->getErrorOutput());
        self::assertStringNotContainsString('hunter2', $tester->getDisplay() . $tester->getErrorOutput());
    }

    #[DataProvider('retentions')]
    public function testItPurgesTheRowsOlderThanTheRetention(int $days, string $limit): void
    {
        $store = new FakeRecordStore();

        $this->tester($store, [$this->check('shop.a', HealthStatus::Ok)], $days)->execute([]);

        self::assertEquals(new \DateTimeImmutable($limit, new \DateTimeZone('UTC')), $store->purgedBefore);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function retentions(): iterable
    {
        yield 'thirty days' => [30, '2026-10-29 10:00:00'];
        yield 'seven days' => [7, '2026-11-21 10:00:00'];
    }

    public function testItSaysHowManyChecksWereRecordedAndHowManyRowsPurged(): void
    {
        $tester = $this->tester(new FakeRecordStore(purged: 3), [$this->check('shop.a', HealthStatus::Ok), $this->check('data.b', HealthStatus::Ok)]);

        $tester->execute([]);

        self::assertStringContainsString('2 contrôles relevés', $tester->getDisplay());
        self::assertStringContainsString('3 lignes purgées', $tester->getDisplay());
    }

    /**
     * @param list<HealthCheckInterface> $checks
     */
    private function tester(FakeRecordStore $store, array $checks, int $retentionDays = 30): CommandTester
    {
        $translator = new Translator('fr');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', TranslationCatalogue::fromFile('fr'), 'fr');
        $logger = new RecordingLogger();

        return new CommandTester(new RecordCommand(
            new HealthCheckRunner($checks, $logger),
            $store,
            new MockClock(self::NOW, 'UTC'),
            $translator,
            $logger,
            $retentionDays,
        ));
    }

    private function check(string $identifier, HealthStatus $status): HealthCheckInterface
    {
        return new FakeCheck($identifier, HealthCategory::from(explode('.', $identifier)[0]), static fn (): HealthResult => new HealthResult($status, new TranslatableMessage('Summary of ' . $identifier)));
    }
}
