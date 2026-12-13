<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Unit\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\FakeCatalogReader;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\RecordingLogger;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\ResultAssertions;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CatalogFindings;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CatalogIssue;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ProductsOutOfStockCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ProductsWithoutImageCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ProductsWithoutPriceCheck;

/**
 * The three catalog probes (US-301) with a fake reader: one aggregated result per probe.
 */
final class CatalogChecksTest extends TestCase
{
    use ResultAssertions;

    /**
     * @return iterable<string, array{class-string<HealthCheckInterface>, CatalogIssue, string}>
     */
    public static function probes(): iterable
    {
        yield 'without price' => [ProductsWithoutPriceCheck::class, CatalogIssue::WithoutPrice, 'shop.products_without_price'];
        yield 'without image' => [ProductsWithoutImageCheck::class, CatalogIssue::WithoutImage, 'shop.products_without_image'];
        yield 'out of stock' => [ProductsOutOfStockCheck::class, CatalogIssue::OutOfStock, 'shop.products_out_of_stock'];
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     */
    #[DataProvider('probes')]
    public function testACompleteCatalogIsOkWithoutDetailNorLink(string $class, CatalogIssue $issue, string $identifier): void
    {
        $result = $this->execute($class, new CatalogFindings());

        self::assertSummary($result, HealthStatus::Ok, 'tmonier_platform_health.' . $identifier . '.ok');
        self::assertNull($result->detail);
        self::assertNull($result->action);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     */
    #[DataProvider('probes')]
    public function testSevenProductsGiveOneWarningWithTheCountByChannelAndALinkToTheProductGrid(string $class, CatalogIssue $issue, string $identifier): void
    {
        $result = $this->execute($class, new CatalogFindings(7, false, ['B2B' => 5, 'Outlet' => 2]));

        self::assertSummary($result, HealthStatus::Warning, 'tmonier_platform_health.' . $identifier . '.some', ['%count%' => 7]);
        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'B2B (5), Outlet (2)']);
        self::assertSame('sylius_admin_product_index', $result->action?->route);
        self::assertSame(['criteria[enabled]' => 'true'], $result->action->parameters);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     */
    #[DataProvider('probes')]
    public function testTheDetailNamesFiveChannelsThenAnEllipsis(string $class, CatalogIssue $issue, string $identifier): void
    {
        $perChannel = ['A' => 1, 'B' => 1, 'C' => 1, 'D' => 1, 'E' => 1, 'F' => 1];
        $result = $this->execute($class, new CatalogFindings(6, false, $perChannel));

        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'A (1), B (1), C (1), D (1), E (1) …']);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     */
    #[DataProvider('probes')]
    public function testBeyondTheLimitTheSummarySaysMoreThanAndTheDetailDoesNotCount(string $class, CatalogIssue $issue, string $identifier): void
    {
        $result = $this->execute($class, new CatalogFindings(500, true, ['B2B' => 300, 'Outlet' => 200]));

        self::assertSummary($result, HealthStatus::Warning, 'tmonier_platform_health.' . $identifier . '.over', ['%max%' => 500]);
        self::assertDetail($result, 'tmonier_platform_health.shop.channels', ['%channels%' => 'B2B, Outlet']);
        self::assertStringNotContainsString('%count%', self::serialized($result));
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     */
    #[DataProvider('probes')]
    public function testProductsOnNoChannelStillGiveTheLinkWithoutDetail(string $class, CatalogIssue $issue, string $identifier): void
    {
        $result = $this->execute($class, new CatalogFindings(2));

        self::assertSummary($result, HealthStatus::Warning, 'tmonier_platform_health.' . $identifier . '.some', ['%count%' => 2]);
        self::assertNull($result->detail);
        self::assertSame('sylius_admin_product_index', $result->action?->route);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     */
    #[DataProvider('probes')]
    public function testTheProbeAsksItsOwnIssueOnce(string $class, CatalogIssue $issue, string $identifier): void
    {
        $reader = new FakeCatalogReader();
        (new $class($reader))->run();

        self::assertSame([$issue], $reader->asked);
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     */
    #[DataProvider('probes')]
    public function testAReaderThatFailsGivesUnknownAndTheErrorIsLoggedWithNothingSensitiveOnScreen(string $class, CatalogIssue $issue, string $identifier): void
    {
        $logger = new RecordingLogger();
        $secret = 'SQLSTATE[HY000] mysql://root:hunter2@db.internal:3306/shop';
        $check = new $class(new FakeCatalogReader(failure: new \RuntimeException($secret)));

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
    private function execute(string $class, CatalogFindings $answer): HealthResult
    {
        return (new $class(new FakeCatalogReader($answer)))->run();
    }
}
