<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Integration;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Core\Model\ChannelPricing;
use Sylius\Component\Core\Model\Product;
use Sylius\Component\Core\Model\ProductImage;
use Sylius\Component\Core\Model\ProductVariant;
use Sylius\Component\Currency\Model\Currency;
use Sylius\Component\Locale\Model\Locale;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\RecordingConnection;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CatalogFindings;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CatalogIssue;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CatalogReaderInterface;
use Tmonier\SyliusPlatformHealthPlugin\Shop\DbalCatalogReader;

/**
 * The catalog probes against the database of the test application (MySQL, MariaDB and PostgreSQL in the CI): the SQL
 * really runs, on rows put in a transaction that is rolled back.
 */
final class CatalogChecksTest extends KernelTestCase
{
    private const PREFIX = 'US301 ';

    private EntityManagerInterface $entityManager;

    private Channel $b2b;

    private Channel $outlet;

    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
        $this->entityManager->getConnection()->beginTransaction();
        $locale = new Locale();
        $locale->setCode('yy_YY');
        $currency = new Currency();
        $currency->setCode('YYY');
        $this->entityManager->persist($locale);
        $this->entityManager->persist($currency);
        $this->b2b = $this->channel('B2B', $locale, $currency);
        $this->outlet = $this->channel('Outlet', $locale, $currency);
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }
        $this->entityManager->clear();
        parent::tearDown();
    }

    public function testThePluginShipsTheThreeCatalogProbesWithoutAnyConfiguration(): void
    {
        $runner = self::getContainer()->get('tmonier_sylius_platform_health.test.runner');
        self::assertInstanceOf(HealthCheckRunner::class, $runner);
        $categories = [];
        foreach ($runner->run() as $report) {
            $categories[$report->identifier] = $report->category;
        }

        foreach (CatalogIssue::cases() as $issue) {
            self::assertSame(HealthCategory::Shop, $categories[$issue->identifier()] ?? null, $issue->identifier());
        }
    }

    /**
     * @return iterable<string, array{CatalogIssue}>
     */
    public static function issues(): iterable
    {
        foreach (CatalogIssue::cases() as $issue) {
            yield $issue->identifier() => [$issue];
        }
    }

    #[DataProvider('issues')]
    public function testAnEnabledProductWithTheProblemIsCountedOnItsChannel(CatalogIssue $issue): void
    {
        $this->product('broken', $issue);

        self::assertSame(1, $this->ours($issue)['B2B'] ?? null);
    }

    #[DataProvider('issues')]
    public function testACompleteProductIsNotCounted(CatalogIssue $issue): void
    {
        $this->product('complete', null);

        self::assertSame([], $this->ours($issue));
    }

    #[DataProvider('issues')]
    public function testADisabledProductIsIgnored(CatalogIssue $issue): void
    {
        $this->product('disabled', $issue, enabled: false);

        self::assertSame([], $this->ours($issue));
    }

    #[DataProvider('issues')]
    public function testAProductWithAnotherProblemIsNotCounted(CatalogIssue $issue): void
    {
        $other = CatalogIssue::WithoutImage === $issue ? CatalogIssue::WithoutPrice : CatalogIssue::WithoutImage;
        $this->product('other', $other);

        self::assertSame([], $this->ours($issue));
    }

    public function testAProductPricedOnOneChannelOnlyIsCountedOnTheOtherOne(): void
    {
        $this->product('half priced', CatalogIssue::WithoutPrice, channels: [$this->b2b, $this->outlet], pricedOn: [$this->b2b]);

        self::assertSame(['Outlet' => 1], $this->ours(CatalogIssue::WithoutPrice));
    }

    public function testAPriceOnAChannelWhereTheProductIsNotPublishedDoesNotCount(): void
    {
        $this->product('priced elsewhere', CatalogIssue::WithoutPrice, channels: [$this->b2b], pricedOn: [$this->outlet]);

        self::assertSame(['B2B' => 1], $this->ours(CatalogIssue::WithoutPrice));
    }

    public function testAChannelPricingWithoutAmountIsNoPrice(): void
    {
        $this->product('null price', null, priced: false, nullPricing: true);

        self::assertSame(['B2B' => 1], $this->ours(CatalogIssue::WithoutPrice));
    }

    public function testTheCountBySeveralChannelsAndProducts(): void
    {
        $this->product('one', CatalogIssue::WithoutImage, channels: [$this->b2b, $this->outlet]);
        $this->product('two', CatalogIssue::WithoutImage);

        $findings = $this->reader()->affectedProducts(CatalogIssue::WithoutImage);

        self::assertGreaterThanOrEqual(2, $findings->count);
        self::assertSame(['B2B' => 2, 'Outlet' => 1], $this->ours(CatalogIssue::WithoutImage));
    }

    public function testAnUntrackedVariantIsNeverOutOfStock(): void
    {
        $this->product('untracked', null, tracked: false, onHand: 0);

        self::assertSame([], $this->ours(CatalogIssue::OutOfStock));
    }

    public function testStockHeldByCartsDoesNotCount(): void
    {
        $this->product('held', null, tracked: true, onHand: 5, onHold: 5);

        self::assertSame(['B2B' => 1], $this->ours(CatalogIssue::OutOfStock));
    }

    public function testOneAvailableVariantIsEnoughForTheProductToBeOrderable(): void
    {
        $product = $this->product('mixed', null, tracked: true, onHand: 0);
        $this->variant($product, 'second', tracked: true, onHand: 3, onHold: 1, priced: [$this->b2b]);
        $this->entityManager->flush();

        self::assertSame([], $this->ours(CatalogIssue::OutOfStock));
    }

    public function testBeyondTheLimitTheReaderStopsAndSaysSo(): void
    {
        for ($i = 0; $i <= CatalogReaderInterface::LIMIT; ++$i) {
            $this->product(sprintf('bulk %03d', $i), CatalogIssue::WithoutImage, flush: false);
        }
        $this->entityManager->flush();

        $findings = $this->reader()->affectedProducts(CatalogIssue::WithoutImage);

        self::assertSame(CatalogReaderInterface::LIMIT, $findings->count);
        self::assertTrue($findings->beyondLimit);
    }

    #[DataProvider('issues')]
    public function testTheReaderRunsOneReadOnlyBoundedQueryAndNeverCounts(CatalogIssue $issue): void
    {
        $connection = RecordingConnection::over($this->entityManager->getConnection());
        $findings = (new DbalCatalogReader($connection))->affectedProducts($issue);

        self::assertInstanceOf(CatalogFindings::class, $findings);

        self::assertCount(1, $connection->statements);
        self::assertMatchesRegularExpression('/^\s*SELECT\b/i', $connection->statements[0]);
        self::assertMatchesRegularExpression('/\bLIMIT\s+501\b/i', $connection->statements[0]);
        self::assertDoesNotMatchRegularExpression('/COUNT\s*\(/i', $connection->statements[0]);
    }

    /**
     * The count by channel of the rows of this test only (the test database may hold other products).
     *
     * @return array<string, int>
     */
    private function ours(CatalogIssue $issue): array
    {
        return array_intersect_key($this->reader()->affectedProducts($issue)->perChannel, [$this->b2b->getName() => 1, $this->outlet->getName() => 1]);
    }

    private function reader(): CatalogReaderInterface
    {
        $reader = self::getContainer()->get('tmonier_sylius_platform_health.test.shop.catalog_reader');
        self::assertInstanceOf(CatalogReaderInterface::class, $reader);

        return $reader;
    }

    private function channel(string $name, Locale $locale, Currency $currency): Channel
    {
        $channel = new Channel();
        $channel->setCode('us301_' . strtolower($name));
        $channel->setName($name);
        $channel->setEnabled(true);
        $channel->setTaxCalculationStrategy('order_items_based');
        $channel->setDefaultLocale($locale);
        $channel->setBaseCurrency($currency);
        $this->entityManager->persist($channel);

        return $channel;
    }

    /**
     * A product that has everything it needs, except what $lacks names.
     *
     * @param list<Channel>|null $channels published on; the B2B channel by default
     * @param list<Channel>|null $pricedOn priced on; every channel it is published on by default
     */
    private function product(
        string $name,
        ?CatalogIssue $lacks,
        bool $enabled = true,
        ?array $channels = null,
        ?array $pricedOn = null,
        bool $priced = true,
        bool $tracked = true,
        int $onHand = 10,
        int $onHold = 0,
        bool $flush = true,
        bool $nullPricing = false,
    ): Product {
        $channels ??= [$this->b2b];
        $product = new Product();
        $product->setCode('us301_' . md5($name));
        $product->setCurrentLocale('en_US');
        $product->setFallbackLocale('en_US');
        $product->setName(self::PREFIX . $name);
        $product->setSlug('us301-' . md5($name));
        $product->setEnabled($enabled);
        foreach ($channels as $channel) {
            $product->addChannel($channel);
        }
        if (CatalogIssue::WithoutImage !== $lacks) {
            $image = new ProductImage();
            $image->setType('main');
            $image->setPath('us301/' . md5($name) . '.jpg');
            $product->addImage($image);
        }
        $this->entityManager->persist($product);
        if (CatalogIssue::OutOfStock === $lacks) {
            $tracked = true;
            $onHand = 0;
        }
        $pricing = $priced && CatalogIssue::WithoutPrice !== $lacks ? ($pricedOn ?? $channels) : [];
        $this->variant($product, 'main', $tracked, $onHand, $onHold, $pricing, $nullPricing ? $channels : []);
        if ($flush) {
            $this->entityManager->flush();
        }

        return $product;
    }

    /**
     * @param list<Channel> $priced
     * @param list<Channel> $unpriced channels with a pricing row that has no amount
     */
    private function variant(Product $product, string $code, bool $tracked, int $onHand, int $onHold = 0, array $priced = [], array $unpriced = []): void
    {
        $variant = new ProductVariant();
        $variant->setCode($product->getCode() . '_' . $code);
        $variant->setProduct($product);
        $variant->setCurrentLocale('en_US');
        $variant->setFallbackLocale('en_US');
        $variant->setTracked($tracked);
        $variant->setOnHand($onHand);
        $variant->setOnHold($onHold);
        foreach ([$priced, $unpriced] as $position => $channels) {
            foreach ($channels as $channel) {
                $pricing = new ChannelPricing();
                $pricing->setChannelCode($channel->getCode());
                $pricing->setPrice(0 === $position ? 1000 : null);
                $variant->addChannelPricing($pricing);
            }
        }
        $this->entityManager->persist($variant);
    }
}
