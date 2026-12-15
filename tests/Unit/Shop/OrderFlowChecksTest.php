<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Unit\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\FakeOrderFlowReader;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\RecordingLogger;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\ResultAssertions;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CartsAbandonedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CartWindows;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrderFindings;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrdersUnpaidCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrdersUnshippedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentOutcomes;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentsFailedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\StalledOrders;

/**
 * The four order flow probes (US-302) with a fake reader and a mock clock: one aggregated result per probe, the table of
 * boundaries of the story one line per line (rule 33).
 */
final class OrderFlowChecksTest extends TestCase
{
    use ResultAssertions;

    private const NOW = '2026-12-15 12:00:00';

    /**
     * @return iterable<string, array{class-string<OrdersUnshippedCheck|OrdersUnpaidCheck>, StalledOrders, string, int}>
     */
    public static function stalledProbes(): iterable
    {
        yield 'unshipped' => [OrdersUnshippedCheck::class, StalledOrders::Unshipped, 'shop.orders_unshipped', 3];
        yield 'unpaid' => [OrdersUnpaidCheck::class, StalledOrders::Unpaid, 'shop.orders_unpaid', 30];
    }

    /**
     * @param class-string<OrdersUnshippedCheck|OrdersUnpaidCheck> $class
     */
    #[DataProvider('stalledProbes')]
    public function testNoStalledOrderIsOkWithoutDetailNorLink(string $class, StalledOrders $issue, string $identifier, int $days): void
    {
        $result = $this->stalled($class, $days, new OrderFindings());

        self::assertSummary($result, HealthStatus::Ok, 'tmonier_platform_health.' . $identifier . '.ok', ['%days%' => $days]);
        self::assertNull($result->detail);
        self::assertNull($result->action);
    }

    /**
     * @param class-string<OrdersUnshippedCheck|OrdersUnpaidCheck> $class
     */
    #[DataProvider('stalledProbes')]
    public function testTwoOrdersOnOneChannelGiveOneWarningWithTheCountAndTheLinkFilteredOnNewAndThatChannel(string $class, StalledOrders $issue, string $identifier, int $days): void
    {
        $result = $this->stalled($class, $days, new OrderFindings(2, false, ['B2B' => 2], ['B2B' => 7]));

        self::assertSummary($result, HealthStatus::Warning, 'tmonier_platform_health.' . $identifier . '.some', ['%count%' => 2, '%days%' => $days]);
        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'B2B (2)']);
        self::assertSame('sylius_admin_order_index', $result->action?->route);
        self::assertSame(['criteria[state]' => 'new', 'criteria[channel]' => 7], $result->action->parameters);
    }

    /**
     * @param class-string<OrdersUnshippedCheck|OrdersUnpaidCheck> $class
     */
    #[DataProvider('stalledProbes')]
    public function testSeveralChannelsAreNamedAndTheLinkIsNotFilteredOnOneOfThem(string $class, StalledOrders $issue, string $identifier, int $days): void
    {
        $result = $this->stalled($class, $days, new OrderFindings(3, false, ['B2B' => 2, 'Outlet' => 1], ['B2B' => 7, 'Outlet' => 8]));

        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'B2B (2), Outlet (1)']);
        self::assertSame(['criteria[state]' => 'new'], $result->action?->parameters);
    }

    /**
     * @param class-string<OrdersUnshippedCheck|OrdersUnpaidCheck> $class
     */
    #[DataProvider('stalledProbes')]
    public function testBeyondTheLimitTheSummarySaysMoreThanTheDetailDoesNotCountAndTheLinkIsNotFiltered(string $class, StalledOrders $issue, string $identifier, int $days): void
    {
        $result = $this->stalled($class, $days, new OrderFindings(500, true, ['B2B' => 500], ['B2B' => 7]));

        self::assertSummary($result, HealthStatus::Warning, 'tmonier_platform_health.' . $identifier . '.over', ['%max%' => 500, '%days%' => $days]);
        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'B2B']);
        self::assertSame(['criteria[state]' => 'new'], $result->action?->parameters);
        self::assertStringNotContainsString('%count%', self::serialized($result));
    }

    /**
     * @param class-string<OrdersUnshippedCheck|OrdersUnpaidCheck> $class
     */
    #[DataProvider('stalledProbes')]
    public function testTheDetailNamesFiveChannelsThenAnEllipsis(string $class, StalledOrders $issue, string $identifier, int $days): void
    {
        $perChannel = ['A' => 1, 'B' => 1, 'C' => 1, 'D' => 1, 'E' => 1, 'F' => 1];
        $result = $this->stalled($class, $days, new OrderFindings(6, false, $perChannel, array_map(static fn (int $count): int => $count, $perChannel)));

        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'A (1), B (1), C (1), D (1), E (1) …']);
    }

    /**
     * Strictly older than the delay: the reader is asked for the orders completed before "now minus the delay", so an
     * order placed exactly 3 days ago (30 for the unpaid ones) is ok and one second more is a warning (the SQL boundary
     * is run by the integration test).
     *
     * @param class-string<OrdersUnshippedCheck|OrdersUnpaidCheck> $class
     */
    #[DataProvider('stalledProbes')]
    public function testTheReaderIsAskedForTheOrdersCompletedBeforeNowMinusTheDelay(string $class, StalledOrders $issue, string $identifier, int $days): void
    {
        $reader = new FakeOrderFlowReader();
        (new $class($reader, new MockClock(self::NOW), $days))->run();

        self::assertEquals([[$issue, (new \DateTimeImmutable(self::NOW))->modify('-' . $days . ' days')]], $reader->stalledAsked);
    }

    /**
     * @param class-string<OrdersUnshippedCheck|OrdersUnpaidCheck> $class
     */
    #[DataProvider('stalledProbes')]
    public function testAConfiguredDelayReplacesTheDefaultOne(string $class, StalledOrders $issue, string $identifier, int $days): void
    {
        $reader = new FakeOrderFlowReader(new OrderFindings(1, false, ['B2B' => 1], ['B2B' => 7]));
        $result = (new $class($reader, new MockClock(self::NOW), 45))->run();

        self::assertCount(1, $reader->stalledAsked);
        self::assertEquals((new \DateTimeImmutable(self::NOW))->modify('-45 days'), $reader->stalledAsked[0][1]);
        self::assertSummary($result, HealthStatus::Warning, 'tmonier_platform_health.' . $identifier . '.some', ['%days%' => 45]);
    }

    /**
     * @return iterable<string, array{int, int, HealthStatus}>
     */
    public static function paymentBoundaries(): iterable
    {
        yield 'no payment' => [0, 0, HealthStatus::Ok];
        yield '2 failures out of 2: under the minimum' => [2, 0, HealthStatus::Ok];
        yield '3 failures out of 15 (20 %)' => [3, 12, HealthStatus::Warning];
        yield '3 failures out of 16 (18.75 %)' => [3, 13, HealthStatus::Ok];
        yield '5 failures out of 10 (50 %)' => [5, 5, HealthStatus::Critical];
        yield '5 failures out of 11 (45 %)' => [5, 6, HealthStatus::Warning];
        yield '4 failures out of 4: under 5 failures' => [4, 0, HealthStatus::Warning];
        yield '6 failures and 4 completed' => [6, 4, HealthStatus::Critical];
        yield '10 failures out of 100 (10 %)' => [10, 90, HealthStatus::Ok];
    }

    #[DataProvider('paymentBoundaries')]
    public function testThePaymentsOfTheLastDayAreJudgedByTheFailuresAndTheirRate(int $failed, int $completed, HealthStatus $expected): void
    {
        $result = $this->payments(new PaymentOutcomes($failed, $completed, $failed > 0 ? ['B2B' => $failed] : []));

        self::assertSame($expected, $result->status);
    }

    public function testAWaveOfFailuresGivesTheCountsTheRateTheChannelsAndTheLinkToTheFailedPayments(): void
    {
        $result = $this->payments(new PaymentOutcomes(6, 4, ['B2B' => 4, 'Outlet' => 2]));

        self::assertSummary($result, HealthStatus::Critical, 'tmonier_platform_health.shop.payments_failed.some', ['%failed%' => 6, '%total%' => 10, '%rate%' => 60]);
        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'B2B (4), Outlet (2)']);
        self::assertSame('sylius_admin_payment_index', $result->action?->route);
        self::assertSame(['criteria[state]' => 'failed'], $result->action->parameters);
    }

    public function testAHealthyPaymentFlowIsOkWithoutLink(): void
    {
        $result = $this->payments(new PaymentOutcomes(2, 8, ['B2B' => 2]));

        self::assertSummary($result, HealthStatus::Ok, 'tmonier_platform_health.shop.payments_failed.ok');
        self::assertNull($result->action);
    }

    public function testThePaymentsAreReadOverTheLast24Hours(): void
    {
        $reader = new FakeOrderFlowReader();
        (new PaymentsFailedCheck($reader, new MockClock(self::NOW)))->run();

        self::assertEquals([(new \DateTimeImmutable(self::NOW))->modify('-24 hours')], $reader->paymentsAsked);
    }

    /**
     * @return iterable<string, array{CartWindows, HealthStatus, string}>
     */
    public static function cartBoundaries(): iterable
    {
        yield 'no cart' => [new CartWindows(), HealthStatus::Ok, 'too_few'];
        yield '19 carts in the previous window' => [new CartWindows(10, 10, 5, 14), HealthStatus::Ok, 'too_few'];
        yield '19 carts in the current window' => [new CartWindows(10, 9, 9, 21), HealthStatus::Ok, 'too_few'];
        yield '30 % then 45 %: 15 points exactly' => [new CartWindows(9, 11, 9, 21), HealthStatus::Warning, 'rise'];
        yield '30 % then 44 %' => [new CartWindows(11, 14, 9, 21), HealthStatus::Ok, 'ok'];
        yield 'a rate that falls' => [new CartWindows(2, 18, 9, 21), HealthStatus::Ok, 'ok'];
        yield 'the same rate' => [new CartWindows(9, 21, 9, 21), HealthStatus::Ok, 'ok'];
        yield 'exactly 20 carts in each window' => [new CartWindows(12, 8, 4, 16), HealthStatus::Warning, 'rise'];
    }

    #[DataProvider('cartBoundaries')]
    public function testTheAbandonedCartRateIsComparedWithThePreviousWindow(CartWindows $windows, HealthStatus $expected, string $key): void
    {
        $result = $this->carts($windows);

        self::assertSummary($result, $expected, 'tmonier_platform_health.shop.carts_abandoned.' . $key);
        self::assertNull($result->action);
    }

    public function testARiseGivesTheTwoRatesAndThePoints(): void
    {
        $result = $this->carts(new CartWindows(9, 11, 9, 21));

        self::assertSummary($result, HealthStatus::Warning, 'tmonier_platform_health.shop.carts_abandoned.rise', ['%previous%' => 30, '%current%' => 45, '%points%' => 15]);
    }

    public function testTooFewCartsDisplayNoRate(): void
    {
        $result = $this->carts(new CartWindows(10, 9, 9, 21));

        self::assertSame('tmonier_platform_health.shop.carts_abandoned.too_few[]', self::serialized($result));
        self::assertNull($result->detail);
    }

    public function testTheCartsAreReadFromNow(): void
    {
        $reader = new FakeOrderFlowReader();
        (new CartsAbandonedCheck($reader, new MockClock(self::NOW)))->run();

        self::assertEquals([new \DateTimeImmutable(self::NOW)], $reader->cartsAsked);
    }

    /**
     * @return iterable<string, array{HealthCheckInterface, string}>
     */
    public static function allProbes(): iterable
    {
        $clock = new MockClock(self::NOW);
        $broken = static fn (): FakeOrderFlowReader => new FakeOrderFlowReader(failure: new \RuntimeException('SQLSTATE[HY000] mysql://root:hunter2@db.internal:3306/shop'));

        yield 'unshipped' => [new OrdersUnshippedCheck($broken(), $clock, 3), 'shop.orders_unshipped'];
        yield 'unpaid' => [new OrdersUnpaidCheck($broken(), $clock, 30), 'shop.orders_unpaid'];
        yield 'payments' => [new PaymentsFailedCheck($broken(), $clock), 'shop.payments_failed'];
        yield 'carts' => [new CartsAbandonedCheck($broken(), $clock), 'shop.carts_abandoned'];
    }

    #[DataProvider('allProbes')]
    public function testAReaderThatFailsGivesUnknownAndTheErrorIsLoggedWithNothingSensitiveOnScreen(HealthCheckInterface $check, string $identifier): void
    {
        $logger = new RecordingLogger();

        $report = (new HealthCheckRunner([$check], $logger))->run()[0];

        self::assertSame($identifier, $report->identifier);
        self::assertSummary($report->result, HealthStatus::Unknown, 'tmonier_platform_health.result.check_failed');
        self::assertStringNotContainsString('hunter2', self::serialized($report->result));
        self::assertCount(1, $logger->loggedExceptions());
        self::assertSame('SQLSTATE[HY000] mysql://root:hunter2@db.internal:3306/shop', $logger->loggedExceptions()[0]->getMessage());
    }

    /**
     * @param class-string<OrdersUnshippedCheck|OrdersUnpaidCheck> $class
     */
    private function stalled(string $class, int $days, OrderFindings $answer): HealthResult
    {
        return (new $class(new FakeOrderFlowReader($answer), new MockClock(self::NOW), $days))->run();
    }

    private function payments(PaymentOutcomes $answer): HealthResult
    {
        return (new PaymentsFailedCheck(new FakeOrderFlowReader(payments: $answer), new MockClock(self::NOW)))->run();
    }

    private function carts(CartWindows $answer): HealthResult
    {
        return (new CartsAbandonedCheck(new FakeOrderFlowReader(carts: $answer), new MockClock(self::NOW)))->run();
    }
}
