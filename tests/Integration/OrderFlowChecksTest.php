<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Currency\Model\Currency;
use Sylius\Component\Locale\Model\Locale;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\RecordingConnection;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CartWindows;
use Tmonier\SyliusPlatformHealthPlugin\Shop\DbalOrderFlowReader;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrderFlowReaderInterface;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentOutcomes;
use Tmonier\SyliusPlatformHealthPlugin\Shop\StalledOrders;

/**
 * The order flow probes against the database of the test application (MySQL, MariaDB and PostgreSQL in the CI): the SQL
 * really runs, on rows put in a transaction that is rolled back. The dates are fixed far in the past, so that no row of
 * the database interferes, and the reader is given the instant (the clock is injected, nothing here waits).
 */
final class OrderFlowChecksTest extends KernelTestCase
{
    private const NOW = '2020-06-15 12:00:00';

    private EntityManagerInterface $entityManager;

    private Connection $connection;

    private Channel $b2b;

    private Channel $outlet;

    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
        $this->connection = $entityManager->getConnection();
        $this->connection->beginTransaction();
        $locale = new Locale();
        $locale->setCode('zz_ZZ');
        $currency = new Currency();
        $currency->setCode('ZZZ');
        $this->entityManager->persist($locale);
        $this->entityManager->persist($currency);
        $this->b2b = $this->channel('B2B', $locale, $currency);
        $this->outlet = $this->channel('Outlet', $locale, $currency);
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->entityManager->clear();
        parent::tearDown();
    }

    public function testThePluginShipsTheFourOrderFlowProbesInTheShopCategoryWithoutAnyConfiguration(): void
    {
        $runner = self::getContainer()->get('tmonier_sylius_platform_health.test.runner');
        self::assertInstanceOf(HealthCheckRunner::class, $runner);
        $categories = [];
        foreach ($runner->run() as $report) {
            $categories[$report->identifier] = $report->category;
        }

        foreach (['shop.orders_unshipped', 'shop.orders_unpaid', 'shop.payments_failed', 'shop.carts_abandoned'] as $identifier) {
            self::assertSame(HealthCategory::Shop, $categories[$identifier] ?? null, $identifier);
        }
    }

    /**
     * @return iterable<string, array{StalledOrders, int}>
     */
    public static function stalledIssues(): iterable
    {
        yield 'unshipped, 3 days' => [StalledOrders::Unshipped, 3];
        yield 'unpaid, 30 days' => [StalledOrders::Unpaid, 30];
    }

    #[DataProvider('stalledIssues')]
    public function testAnOrderPlacedOneSecondBeyondTheDelayIsCounted(StalledOrders $issue, int $days): void
    {
        $this->order($this->b2b, $issue, $this->ago($days . ' days', 1));

        self::assertSame(['B2B' => 1], $this->stalledOurs($issue, $days));
    }

    #[DataProvider('stalledIssues')]
    public function testAnOrderPlacedExactlyAtTheDelayIsNotCounted(StalledOrders $issue, int $days): void
    {
        $this->order($this->b2b, $issue, $this->ago($days . ' days'));

        self::assertSame([], $this->stalledOurs($issue, $days));
    }

    #[DataProvider('stalledIssues')]
    public function testAnOrderPlacedRecentlyIsNotCounted(StalledOrders $issue, int $days): void
    {
        $this->order($this->b2b, $issue, $this->ago('1 hour'));

        self::assertSame([], $this->stalledOurs($issue, $days));
    }

    #[DataProvider('stalledIssues')]
    public function testOrdersThatAreNotNewAreNotCounted(StalledOrders $issue, int $days): void
    {
        foreach (['cart', 'cancelled', 'fulfilled'] as $state) {
            $this->order($this->b2b, $issue, $this->ago(($days + 1) . ' days'), state: $state);
        }

        self::assertSame([], $this->stalledOurs($issue, $days));
    }

    public function testAnOrderPaidButAlreadyShippedOrNotYetPaidIsNotUnshipped(): void
    {
        $placed = $this->ago('10 days');
        $this->order($this->b2b, StalledOrders::Unshipped, $placed, shippingState: 'shipped');
        $this->order($this->b2b, StalledOrders::Unshipped, $placed, paymentState: 'awaiting_payment');
        $this->order($this->b2b, StalledOrders::Unshipped, $placed, shippingState: 'cart');

        self::assertSame([], $this->stalledOurs(StalledOrders::Unshipped, 3));
    }

    public function testAnOrderAwaitingItsPaymentIsUnpaidWhateverItsShippingStateAndAPaidOneIsNot(): void
    {
        $placed = $this->ago('40 days');
        $this->order($this->b2b, StalledOrders::Unpaid, $placed, shippingState: 'ready');
        $this->order($this->b2b, StalledOrders::Unpaid, $placed, shippingState: 'cart');
        $this->order($this->b2b, StalledOrders::Unpaid, $placed, paymentState: 'paid');

        self::assertSame(['B2B' => 2], $this->stalledOurs(StalledOrders::Unpaid, 30));
    }

    #[DataProvider('stalledIssues')]
    public function testAnOrderWithoutEndOfCheckoutIsNotCounted(StalledOrders $issue, int $days): void
    {
        $this->order($this->b2b, $issue, null);

        self::assertSame([], $this->stalledOurs($issue, $days));
    }

    public function testTheCountBySeveralChannelsGivesTheChannelIdentifiers(): void
    {
        $placed = $this->ago('4 days');
        $this->order($this->b2b, StalledOrders::Unshipped, $placed);
        $this->order($this->b2b, StalledOrders::Unshipped, $placed);
        $this->order($this->outlet, StalledOrders::Unshipped, $placed);

        $findings = $this->reader()->stalledOrders(StalledOrders::Unshipped, $this->ago('3 days'));

        self::assertGreaterThanOrEqual(3, $findings->count);
        self::assertSame(['B2B' => 2, 'Outlet' => 1], array_intersect_key($findings->perChannel, ['B2B' => 1, 'Outlet' => 1]));
        self::assertSame($this->b2b->getId(), $findings->channelIds['B2B'] ?? null);
        self::assertSame($this->outlet->getId(), $findings->channelIds['Outlet'] ?? null);
    }

    public function testBeyondTheLimitTheReaderStopsAndSaysSo(): void
    {
        $placed = $this->ago('4 days');
        for ($i = 0; $i <= OrderFlowReaderInterface::LIMIT; ++$i) {
            $this->order($this->b2b, StalledOrders::Unshipped, $placed);
        }

        $findings = $this->reader()->stalledOrders(StalledOrders::Unshipped, $this->ago('3 days'));

        self::assertSame(OrderFlowReaderInterface::LIMIT, $findings->count);
        self::assertTrue($findings->beyondLimit);
    }

    public function testThePaymentsOfTheLastDayAreCountedByStateAndChannelAndOlderOnesAreIgnored(): void
    {
        $since = $this->ago('24 hours');
        $before = $this->outcomes();
        $order = $this->order($this->b2b, StalledOrders::Unshipped, $this->ago('1 hour'));
        $outletOrder = $this->order($this->outlet, StalledOrders::Unshipped, $this->ago('1 hour'));
        $this->payment($order, 'failed', $since);
        $this->payment($order, 'failed', $this->ago('1 hour'));
        $this->payment($outletOrder, 'failed', $this->ago('2 hours'));
        $this->payment($order, 'failed', $this->ago('24 hours', 1));
        $this->payment($order, 'completed', $this->ago('3 hours'));
        $this->payment($outletOrder, 'completed', $this->ago('23 hours'));
        $this->payment($order, 'completed', $this->ago('25 hours'));
        foreach (['new', 'cart', 'processing', 'cancelled', 'refunded'] as $state) {
            $this->payment($order, $state, $this->ago('1 hour'));
        }

        $after = $this->outcomes();

        self::assertSame(3, $after->failed - $before->failed);
        self::assertSame(2, $after->completed - $before->completed);
        self::assertSame(2, ($after->failedPerChannel['B2B'] ?? 0) - ($before->failedPerChannel['B2B'] ?? 0));
        self::assertSame(1, ($after->failedPerChannel['Outlet'] ?? 0) - ($before->failedPerChannel['Outlet'] ?? 0));
    }

    public function testACartNotTouchedForAnHourIsAbandonedInTheWindowItWasCreatedIn(): void
    {
        $before = $this->carts();
        $this->cart($this->ago('3 hours'), $this->ago('2 hours'));
        $this->cart($this->ago('30 hours'), $this->ago('29 hours'));
        $this->cart($this->ago('47 hours'), $this->ago('40 hours'));

        $after = $this->carts();

        self::assertSame(1, $after->currentAbandoned - $before->currentAbandoned);
        self::assertSame(2, $after->previousAbandoned - $before->previousAbandoned);
        self::assertSame(0, $after->currentPlaced - $before->currentPlaced);
        self::assertSame(0, $after->previousPlaced - $before->previousPlaced);
    }

    public function testACartTouchedFiftyNineMinutesAgoIsNotCountedAndOneTouchedAnHourAgoIs(): void
    {
        $before = $this->carts();
        $this->cart($this->ago('5 hours'), $this->ago('59 minutes'));
        $this->cart($this->ago('5 hours'), $this->ago('60 minutes'));

        self::assertSame(1, $this->carts()->currentAbandoned - $before->currentAbandoned);
    }

    public function testACartNeverUpdatedIsAbandonedFromItsCreation(): void
    {
        $before = $this->carts();
        $this->cart($this->ago('3 hours'), null);
        $this->cart($this->ago('59 minutes'), null);
        $this->cart($this->ago('30 hours'), null);

        $after = $this->carts();

        self::assertSame(1, $after->currentAbandoned - $before->currentAbandoned);
        self::assertSame(1, $after->previousAbandoned - $before->previousAbandoned);
    }

    public function testTheWindowsStartAtTheirOldestInstantAndEndBeforeTheNextOne(): void
    {
        $before = $this->carts();
        $this->cart($this->ago('1 hour'), $this->ago('1 hour'));
        $this->cart($this->ago('24 hours'), $this->ago('20 hours'));
        $this->cart($this->ago('48 hours'), $this->ago('40 hours'));
        $this->cart($this->ago('48 hours', 1), $this->ago('40 hours'));
        $this->cart($this->ago('59 minutes'), $this->ago('59 minutes'));

        $after = $this->carts();

        self::assertSame(1, $after->currentAbandoned - $before->currentAbandoned);
        self::assertSame(1, $after->previousAbandoned - $before->previousAbandoned);
    }

    public function testThePlacedOrdersOfEachWindowAreCountedWhateverTheirState(): void
    {
        $before = $this->carts();
        $this->order($this->b2b, StalledOrders::Unshipped, $this->ago('4 hours'), createdAt: $this->ago('4 hours'));
        $this->order($this->b2b, StalledOrders::Unshipped, $this->ago('4 hours'), state: 'cancelled', createdAt: $this->ago('5 hours'));
        $this->order($this->b2b, StalledOrders::Unshipped, $this->ago('30 hours'), state: 'fulfilled', createdAt: $this->ago('30 hours'));
        $this->order($this->b2b, StalledOrders::Unshipped, $this->ago('50 hours'), createdAt: $this->ago('50 hours'));

        $after = $this->carts();

        self::assertSame(2, $after->currentPlaced - $before->currentPlaced);
        self::assertSame(1, $after->previousPlaced - $before->previousPlaced);
        self::assertSame(0, $after->currentAbandoned - $before->currentAbandoned);
    }

    public function testTheReaderRunsOneReadOnlyBoundedQueryPerQuestion(): void
    {
        $connection = RecordingConnection::over($this->connection);
        $reader = new DbalOrderFlowReader($connection);

        $answers = [
            $reader->stalledOrders(StalledOrders::Unshipped, $this->now()),
            $reader->stalledOrders(StalledOrders::Unpaid, $this->now()),
            $reader->paymentOutcomes($this->now()),
            $reader->cartWindows($this->now()),
        ];

        self::assertCount(4, $answers);
        self::assertCount(4, $connection->statements);
        foreach ($connection->statements as $statement) {
            self::assertMatchesRegularExpression('/^\s*SELECT\b/i', $statement);
            self::assertDoesNotMatchRegularExpression('/\b(INSERT|UPDATE|DELETE)\b/i', $statement);
        }
        self::assertMatchesRegularExpression('/\bLIMIT\s+501\b/i', $connection->statements[0]);
        self::assertMatchesRegularExpression('/\bLIMIT\s+501\b/i', $connection->statements[1]);
    }

    /**
     * The count by channel of the rows of this test only (the test database may hold other orders).
     *
     * @return array<string, int>
     */
    private function stalledOurs(StalledOrders $issue, int $days): array
    {
        $perChannel = $this->reader()->stalledOrders($issue, $this->ago($days . ' days'))->perChannel;

        return array_intersect_key($perChannel, ['B2B' => 1, 'Outlet' => 1]);
    }

    private function outcomes(): PaymentOutcomes
    {
        return $this->reader()->paymentOutcomes($this->ago('24 hours'));
    }

    private function carts(): CartWindows
    {
        return $this->reader()->cartWindows($this->now());
    }

    private function reader(): OrderFlowReaderInterface
    {
        $reader = self::getContainer()->get('tmonier_sylius_platform_health.test.shop.order_flow_reader');
        self::assertInstanceOf(OrderFlowReaderInterface::class, $reader);

        return $reader;
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::NOW);
    }

    /**
     * @param int $beyondSeconds seconds more than the interval, to sit just on the other side of a boundary
     */
    private function ago(string $interval, int $beyondSeconds = 0): \DateTimeImmutable
    {
        return $this->now()->modify('-' . $interval)->modify('-' . $beyondSeconds . ' seconds');
    }

    private function channel(string $name, Locale $locale, Currency $currency): Channel
    {
        $channel = new Channel();
        $channel->setCode('us302_' . strtolower($name));
        $channel->setName($name);
        $channel->setEnabled(true);
        $channel->setTaxCalculationStrategy('order_items_based');
        $channel->setDefaultLocale($locale);
        $channel->setBaseCurrency($currency);
        $this->entityManager->persist($channel);

        return $channel;
    }

    /**
     * An order put straight in the table: the probes read rows, and the ORM would stamp the dates itself.
     */
    private function order(
        Channel $channel,
        StalledOrders $issue,
        ?\DateTimeImmutable $completedAt,
        string $state = 'new',
        ?string $paymentState = null,
        ?string $shippingState = null,
        ?\DateTimeImmutable $createdAt = null,
    ): int {
        $created = $createdAt ?? $completedAt ?? $this->now();
        $id = $this->nextId('sylius_order');
        $this->connection->insert('sylius_order', [
            'id' => $id,
            'state' => $state,
            'items_total' => 1000,
            'adjustments_total' => 0,
            'total' => 1000,
            'created_at' => $this->sql($created),
            'updated_at' => $this->sql($created),
            'checkout_completed_at' => $completedAt instanceof \DateTimeImmutable ? $this->sql($completedAt) : null,
            'currency_code' => 'ZZZ',
            'locale_code' => 'zz_ZZ',
            'checkout_state' => 'completed',
            'payment_state' => $paymentState ?? $issue->paymentState(),
            'shipping_state' => $shippingState ?? $issue->shippingState() ?? 'ready',
            'created_by_guest' => false,
            'channel_id' => $channel->getId(),
        ], ['created_by_guest' => Types::BOOLEAN]);

        return $id;
    }

    /**
     * Rows are put straight in the tables with an explicit identifier: PostgreSQL takes its identifiers from a sequence
     * the raw INSERT does not use, and the rows live in a transaction that is rolled back.
     */
    private function nextId(string $table): int
    {
        $max = $this->connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM ' . $table);
        \assert(\is_numeric($max));

        return 1 + (int) $max;
    }

    private function cart(\DateTimeImmutable $createdAt, ?\DateTimeImmutable $touchedAt): void
    {
        $this->connection->insert('sylius_order', [
            'id' => $this->nextId('sylius_order'),
            'state' => 'cart',
            'items_total' => 0,
            'adjustments_total' => 0,
            'total' => 0,
            'created_at' => $this->sql($createdAt),
            'updated_at' => $touchedAt instanceof \DateTimeImmutable ? $this->sql($touchedAt) : null,
            'currency_code' => 'ZZZ',
            'locale_code' => 'zz_ZZ',
            'checkout_state' => 'cart',
            'payment_state' => 'cart',
            'shipping_state' => 'cart',
            'created_by_guest' => true,
            'channel_id' => $this->b2b->getId(),
        ], ['created_by_guest' => Types::BOOLEAN]);
    }

    private function payment(int $orderId, string $state, \DateTimeImmutable $updatedAt): void
    {
        $this->connection->insert('sylius_payment', [
            'id' => $this->nextId('sylius_payment'),
            'currency_code' => 'ZZZ',
            'amount' => 1000,
            'state' => $state,
            'details' => '{}',
            'created_at' => $this->sql($updatedAt),
            'updated_at' => $this->sql($updatedAt),
            'order_id' => $orderId,
        ]);
    }

    private function sql(\DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}
