<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Unit\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\FakeShopConfigurationReader;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\RecordingLogger;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\ResultAssertions;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;
use Tmonier\SyliusPlatformHealthPlugin\Shop\AffectedChannels;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CurrenciesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\LocalesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentMethodsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShippingMethodsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShopIssue;
use Tmonier\SyliusPlatformHealthPlugin\Shop\TaxRatesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\TaxZoneCheck;

/**
 * The six probes of the shop category (US-300) with a fake reader: one aggregated result per probe.
 */
final class ChannelConfigurationChecksTest extends TestCase
{
    use ResultAssertions;

    /**
     * @return iterable<string, array{class-string<HealthCheckInterface>, ShopIssue, string, HealthStatus, string, array<string, scalar>}>
     */
    public static function probes(): iterable
    {
        yield 'payment methods' => [PaymentMethodsCheck::class, ShopIssue::PaymentMethods, 'shop.payment_methods', HealthStatus::Critical, 'sylius_admin_payment_method_index', ['criteria[enabled]' => 'false']];
        yield 'shipping methods' => [ShippingMethodsCheck::class, ShopIssue::ShippingMethods, 'shop.shipping_methods', HealthStatus::Critical, 'sylius_admin_shipping_method_index', ['criteria[enabled]' => 'false']];
        yield 'locales' => [LocalesCheck::class, ShopIssue::Locales, 'shop.locales', HealthStatus::Critical, 'sylius_admin_channel_index', ['criteria[enabled]' => 'true']];
        yield 'currencies' => [CurrenciesCheck::class, ShopIssue::Currencies, 'shop.currencies', HealthStatus::Critical, 'sylius_admin_channel_index', ['criteria[enabled]' => 'true']];
        yield 'tax zone' => [TaxZoneCheck::class, ShopIssue::TaxZone, 'shop.tax_zone', HealthStatus::Warning, 'sylius_admin_zone_index', []];
        yield 'tax rates' => [TaxRatesCheck::class, ShopIssue::TaxRates, 'shop.tax_rates', HealthStatus::Warning, 'sylius_admin_tax_rate_index', []];
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     * @param array<string, scalar>              $parameters
     */
    #[DataProvider('probes')]
    public function testAShopWithoutAffectedChannelIsOkWithoutLink(string $class, ShopIssue $issue, string $identifier, HealthStatus $status, string $route, array $parameters): void
    {
        $result = $this->execute($class, new AffectedChannels());

        self::assertSummary($result, HealthStatus::Ok, 'tmonier_platform_health.' . $identifier . '.ok');
        self::assertNull($result->detail);
        self::assertNull($result->action);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     * @param array<string, scalar>              $parameters
     */
    #[DataProvider('probes')]
    public function testOneAffectedChannelIsNamedAndLinkedToTheGrid(string $class, ShopIssue $issue, string $identifier, HealthStatus $status, string $route, array $parameters): void
    {
        $result = $this->execute($class, new AffectedChannels(['B2B']));

        self::assertSummary($result, $status, 'tmonier_platform_health.' . $identifier . '.some', ['%count%' => 1]);
        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'B2B']);
        self::assertSame($route, $result->action?->route);
        self::assertSame($parameters, $result->action->parameters);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     * @param array<string, scalar>              $parameters
     */
    #[DataProvider('probes')]
    public function testSeveralAffectedChannelsGiveOneAggregatedResult(string $class, ShopIssue $issue, string $identifier, HealthStatus $status, string $route, array $parameters): void
    {
        $result = $this->execute($class, new AffectedChannels(['B2B', 'Outlet']));

        self::assertSummary($result, $status, 'tmonier_platform_health.' . $identifier . '.some', ['%count%' => 2]);
        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'B2B, Outlet']);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     * @param array<string, scalar>              $parameters
     */
    #[DataProvider('probes')]
    public function testTheDetailNamesFiveChannelsThenAnEllipsis(string $class, ShopIssue $issue, string $identifier, HealthStatus $status, string $route, array $parameters): void
    {
        $result = $this->execute($class, new AffectedChannels(['A', 'B', 'C', 'D', 'E', 'F', 'G']));

        self::assertSummary($result, $result->status, 'tmonier_platform_health.' . $identifier . '.some', ['%count%' => 7]);
        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'A, B, C, D, E …']);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     * @param array<string, scalar>              $parameters
     */
    #[DataProvider('probes')]
    public function testBeyondTheLimitTheSummarySaysMoreThanWithoutCounting(string $class, ShopIssue $issue, string $identifier, HealthStatus $status, string $route, array $parameters): void
    {
        $result = $this->execute($class, new AffectedChannels(['A', 'B', 'C', 'D', 'E', 'F'], true));

        self::assertSummary($result, $status, 'tmonier_platform_health.' . $identifier . '.over', ['%max%' => 500]);
        self::assertStringNotContainsString('%count%', self::serialized($result));
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     * @param array<string, scalar>              $parameters
     */
    #[DataProvider('probes')]
    public function testTheProbeAsksItsOwnIssueOnce(string $class, ShopIssue $issue, string $identifier, HealthStatus $status, string $route, array $parameters): void
    {
        $reader = new FakeShopConfigurationReader();
        (new $class($reader))->run();

        self::assertSame([$issue], $reader->asked);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     * @param array<string, scalar>              $parameters
     */
    #[DataProvider('probes')]
    public function testAReaderThatFailsGivesUnknownAndNothingSensitiveOnScreen(string $class, ShopIssue $issue, string $identifier, HealthStatus $status, string $route, array $parameters): void
    {
        $logger = new RecordingLogger();
        $secret = 'SQLSTATE[HY000] mysql://root:hunter2@db.internal:3306/shop';
        $check = new $class(new FakeShopConfigurationReader(failure: new \RuntimeException($secret)));

        $report = (new HealthCheckRunner([$check], $logger))->run()[0];

        self::assertSame($identifier, $report->identifier);
        self::assertSummary($report->result, HealthStatus::Unknown, 'tmonier_platform_health.result.check_failed');
        self::assertStringNotContainsString('hunter2', self::serialized($report->result));
        self::assertCount(1, $logger->loggedExceptions());
        self::assertSame($secret, $logger->loggedExceptions()[0]->getMessage());
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     */
    private function execute(string $class, AffectedChannels $answer): HealthResult
    {
        return (new $class(new FakeShopConfigurationReader($answer)))->run();
    }
}
