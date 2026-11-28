<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Integration\Admin;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckReport;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPlatformHealthPlugin\History\HistoryBuilder;
use Tmonier\SyliusPlatformHealthPlugin\History\HistoryByCheck;
use Tmonier\SyliusPlatformHealthPlugin\Summary\HealthSummaryBuilder;
use Twig\Environment;

/**
 * The strip of 30 days under each check, rendered by the summary template from a hand-made history: no database.
 */
final class HistoryStripTemplateTest extends KernelTestCase
{
    public function testEachCheckGetsAFoldedStripOfThirtyCellsWithoutAnyScript(): void
    {
        $crawler = $this->render($this->history([$this->record('shop.a', 'ok', '2026-11-28 09:00:00')]));

        $strip = $crawler->filter('[data-test-health-history="shop.a"]');
        self::assertCount(1, $strip);
        self::assertSame('details', $strip->nodeName());
        self::assertNull($strip->attr('open'));
        self::assertCount(30, $strip->filter('li'));
        self::assertCount(0, $strip->filter('script'));
        self::assertCount(1, $strip->filter('summary'));
    }

    public function testACellIsReadWithoutColourItsDateAndItsStatusAreText(): void
    {
        $crawler = $this->render($this->history([
            $this->record('shop.a', 'ok', '2026-11-28 08:00:00'),
            $this->record('shop.a', 'warning', '2026-11-28 09:00:00'),
        ]));

        $today = $crawler->filter('[data-test-health-history="shop.a"] [data-test-health-history-day="2026-11-28"]');
        self::assertCount(1, $today);
        self::assertSame('warning', $today->attr('data-test-health-history-status'));
        self::assertStringContainsString('2026-11-28', $today->text());
        self::assertStringContainsString('Warning', $today->text());
    }

    public function testADayWithoutRecordSaysSoAndIsNotAStatus(): void
    {
        $crawler = $this->render($this->history([$this->record('shop.a', 'unknown', '2026-11-28 09:00:00')]));

        $empty = $crawler->filter('[data-test-health-history="shop.a"] [data-test-health-history-status="none"]');
        self::assertCount(29, $empty);
        self::assertStringContainsString('No record', $empty->first()->text());
        self::assertStringNotContainsString('Not measurable', $empty->first()->text());
        self::assertSame('unknown', $crawler->filter('[data-test-health-history="shop.a"] [data-test-health-history-day="2026-11-28"]')->attr('data-test-health-history-status'));
    }

    public function testNoStripIsDrawnWithoutAHistoryAndNoneForACheckThatIsNoLongerThere(): void
    {
        $history = $this->history([
            $this->record('shop.a', 'ok', '2026-11-28 09:00:00'),
            $this->record('shop.removed', 'critical', '2026-11-28 09:00:00'),
        ]);

        $with = $this->render($history);
        $without = $this->render(null);

        self::assertCount(1, $with->filter('[data-test-health-history]'));
        self::assertCount(0, $with->filter('[data-test-health-history="shop.removed"]'));
        self::assertStringNotContainsString('shop.removed', $with->html());
        self::assertCount(1, $without->filter('[data-test-health-check="shop.a"]'));
        self::assertCount(0, $without->filter('[data-test-health-history]'));
    }

    private function render(?HistoryByCheck $history): Crawler
    {
        self::bootKernel();
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $reports = [new HealthCheckReport('shop.a', HealthCategory::Shop, HealthResult::ok(new TranslatableMessage('Fine')), 1.0)];

        return new Crawler($twig->render('@TmonierSyliusPlatformHealthPlugin/admin/_summary.html.twig', ['categories' => (new HealthSummaryBuilder())->build($reports), 'history' => $history]));
    }

    /**
     * @param list<HealthRecord> $records
     */
    private function history(array $records): HistoryByCheck
    {
        return (new HistoryBuilder())->build($records, new \DateTimeImmutable('2026-11-28 12:00:00', new \DateTimeZone('UTC')));
    }

    private function record(string $identifier, string $status, string $utcDate): HealthRecord
    {
        return new HealthRecord($identifier, 'shop', $status, new \DateTimeImmutable($utcDate, new \DateTimeZone('UTC')));
    }
}
