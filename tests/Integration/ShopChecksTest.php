<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Integration;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Sylius\Component\Addressing\Model\Zone;
use Sylius\Component\Addressing\Model\ZoneInterface;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Core\Model\PaymentMethod;
use Sylius\Component\Core\Model\ShippingMethod;
use Sylius\Component\Core\Model\TaxRate;
use Sylius\Component\Currency\Model\Currency;
use Sylius\Component\Locale\Model\Locale;
use Sylius\Component\Taxation\Model\TaxCategory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\RecordingConnection;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Shop\AffectedChannels;
use Tmonier\SyliusPlatformHealthPlugin\Shop\DbalShopConfigurationReader;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShopConfigurationReaderInterface;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShopIssue;

/**
 * The shop probes against the database of the test application (MySQL, MariaDB and PostgreSQL in the CI): the SQL really
 * runs, on rows put in a transaction that is rolled back.
 */
final class ShopChecksTest extends KernelTestCase
{
    private const PREFIX = 'US300 ';

    private EntityManagerInterface $entityManager;

    private Locale $locale;

    private Currency $currency;

    private ZoneInterface $zoneWithRate;

    private ZoneInterface $zoneWithoutRate;

    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
        $this->entityManager->getConnection()->beginTransaction();
        $this->putSharedRows();
    }

    protected function tearDown(): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }
        $this->entityManager->clear();
        parent::tearDown();
    }

    public function testThePluginShipsTheSixShopProbesWithoutAnyConfiguration(): void
    {
        $runner = self::getContainer()->get('tmonier_sylius_platform_health.test.runner');
        self::assertInstanceOf(HealthCheckRunner::class, $runner);
        $categories = [];
        foreach ($runner->run() as $report) {
            $categories[$report->identifier] = $report->category;
        }

        foreach (ShopIssue::cases() as $issue) {
            self::assertSame(HealthCategory::Shop, $categories[$issue->identifier()] ?? null, $issue->identifier());
        }
    }

    /**
     * @return iterable<string, array{ShopIssue}>
     */
    public static function issues(): iterable
    {
        foreach (ShopIssue::cases() as $issue) {
            yield $issue->identifier() => [$issue];
        }
    }

    #[DataProvider('issues')]
    public function testAnEnabledChannelThatLacksTheConfigurationIsNamed(ShopIssue $issue): void
    {
        $this->channel('lacks', $issue);

        self::assertContains(self::PREFIX . 'lacks', $this->reader()->affectedChannels($issue)->names);
    }

    #[DataProvider('issues')]
    public function testAnEnabledChannelThatIsConfiguredIsNotNamed(ShopIssue $issue): void
    {
        $this->channel('healthy', null);

        self::assertNotContains(self::PREFIX . 'healthy', $this->reader()->affectedChannels($issue)->names);
    }

    #[DataProvider('issues')]
    public function testADisabledChannelIsIgnored(ShopIssue $issue): void
    {
        $this->channel('disabled', $issue, enabled: false);

        self::assertNotContains(self::PREFIX . 'disabled', $this->reader()->affectedChannels($issue)->names);
    }

    #[DataProvider('issues')]
    public function testAChannelLackingAnotherConfigurationIsNotNamed(ShopIssue $issue): void
    {
        $other = ShopIssue::PaymentMethods === $issue ? ShopIssue::Locales : ShopIssue::PaymentMethods;
        $this->channel('other', $other);

        self::assertNotContains(self::PREFIX . 'other', $this->reader()->affectedChannels($issue)->names);
    }

    public function testADisabledPaymentMethodDoesNotCount(): void
    {
        $this->channel('only disabled payment', ShopIssue::PaymentMethods, disabledMethods: true);

        self::assertContains(self::PREFIX . 'only disabled payment', $this->reader()->affectedChannels(ShopIssue::PaymentMethods)->names);
    }

    public function testADisabledShippingMethodDoesNotCount(): void
    {
        $this->channel('only disabled shipping', ShopIssue::ShippingMethods, disabledMethods: true);

        self::assertContains(self::PREFIX . 'only disabled shipping', $this->reader()->affectedChannels(ShopIssue::ShippingMethods)->names);
    }

    public function testBeyondTheLimitTheReaderStopsAndSaysSo(): void
    {
        for ($i = 0; $i <= ShopConfigurationReaderInterface::LIMIT; ++$i) {
            $this->channel(sprintf('bulk %03d', $i), ShopIssue::PaymentMethods, flush: false);
        }
        $this->entityManager->flush();

        $affected = $this->reader()->affectedChannels(ShopIssue::PaymentMethods);

        self::assertCount(ShopConfigurationReaderInterface::LIMIT, $affected->names);
        self::assertTrue($affected->beyondLimit);
    }

    #[DataProvider('issues')]
    public function testTheReaderRunsOneReadOnlyQueryAndNeverCounts(ShopIssue $issue): void
    {
        $connection = RecordingConnection::over($this->entityManager->getConnection());
        $affected = (new DbalShopConfigurationReader($connection))->affectedChannels($issue);

        self::assertInstanceOf(AffectedChannels::class, $affected);

        self::assertCount(1, $connection->statements);
        self::assertMatchesRegularExpression('/^\s*SELECT\b/i', $connection->statements[0]);
        self::assertDoesNotMatchRegularExpression('/COUNT\s*\(/i', $connection->statements[0]);
    }

    private function reader(): ShopConfigurationReaderInterface
    {
        $reader = self::getContainer()->get('tmonier_sylius_platform_health.test.shop.configuration_reader');
        self::assertInstanceOf(ShopConfigurationReaderInterface::class, $reader);

        return $reader;
    }

    private function putSharedRows(): void
    {
        $this->locale = new Locale();
        $this->locale->setCode('zz_ZZ');
        $this->currency = new Currency();
        $this->currency->setCode('ZZZ');
        $this->zoneWithRate = $this->zone('with rate');
        $this->zoneWithoutRate = $this->zone('without rate');
        $category = new TaxCategory();
        $category->setCode('us300');
        $category->setName(self::PREFIX . 'category');
        $rate = new TaxRate();
        $rate->setCode('us300');
        $rate->setName(self::PREFIX . 'rate');
        $rate->setAmount(0.2);
        $rate->setIncludedInPrice(false);
        $rate->setCalculator('default');
        $rate->setZone($this->zoneWithRate);
        $rate->setCategory($category);
        foreach ([$this->locale, $this->currency, $category, $rate] as $row) {
            $this->entityManager->persist($row);
        }
        $this->entityManager->flush();
    }

    private function zone(string $name): ZoneInterface
    {
        $zone = new Zone();
        $zone->setCode('us300_' . str_replace(' ', '_', $name));
        $zone->setName(self::PREFIX . $name);
        $zone->setType(ZoneInterface::TYPE_COUNTRY);
        $zone->setScope('all');
        $this->entityManager->persist($zone);

        return $zone;
    }

    /**
     * A channel that has everything a channel needs, except what $lacks names.
     */
    private function channel(string $name, ?ShopIssue $lacks, bool $enabled = true, bool $disabledMethods = false, bool $flush = true): void
    {
        $channel = new Channel();
        $channel->setCode('us300_' . md5($name));
        $channel->setName(self::PREFIX . $name);
        $channel->setEnabled($enabled);
        $channel->setTaxCalculationStrategy('order_items_based');
        $channel->setDefaultLocale($this->locale);
        $channel->setBaseCurrency($this->currency);
        if (ShopIssue::Locales !== $lacks) {
            $channel->addLocale($this->locale);
        }
        if (ShopIssue::Currencies !== $lacks) {
            $channel->addCurrency($this->currency);
        }
        if (ShopIssue::TaxZone !== $lacks) {
            $channel->setDefaultTaxZone(ShopIssue::TaxRates === $lacks ? $this->zoneWithoutRate : $this->zoneWithRate);
        }
        $this->entityManager->persist($channel);
        if (ShopIssue::PaymentMethods !== $lacks || $disabledMethods) {
            $this->paymentMethod($name, $channel, !$disabledMethods);
        }
        if (ShopIssue::ShippingMethods !== $lacks || $disabledMethods) {
            $this->shippingMethod($name, $channel, !$disabledMethods);
        }
        if ($flush) {
            $this->entityManager->flush();
        }
    }

    private function paymentMethod(string $name, Channel $channel, bool $enabled): void
    {
        $method = new PaymentMethod();
        $method->setCode('us300_p_' . md5($name));
        $method->setCurrentLocale('en_US');
        $method->setFallbackLocale('en_US');
        $method->setName(self::PREFIX . $name);
        $method->setEnabled($enabled);
        $method->addChannel($channel);
        $this->entityManager->persist($method);
    }

    private function shippingMethod(string $name, Channel $channel, bool $enabled): void
    {
        $method = new ShippingMethod();
        $method->setCode('us300_s_' . md5($name));
        $method->setCurrentLocale('en_US');
        $method->setFallbackLocale('en_US');
        $method->setName(self::PREFIX . $name);
        $method->setEnabled($enabled);
        $method->setCalculator('flat_rate');
        $method->setConfiguration([]);
        $method->setZone($this->zoneWithRate);
        $method->addChannel($channel);
        $this->entityManager->persist($method);
    }
}
