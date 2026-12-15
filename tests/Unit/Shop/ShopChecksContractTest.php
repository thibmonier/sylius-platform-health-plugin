<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Unit\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CartsAbandonedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CatalogIssue;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CurrenciesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\LocalesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrdersUnpaidCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrdersUnshippedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentMethodsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentsFailedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ProductsOutOfStockCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ProductsWithoutImageCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ProductsWithoutPriceCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShippingMethodsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShopIssue;
use Tmonier\SyliusPlatformHealthPlugin\Shop\StalledOrders;
use Tmonier\SyliusPlatformHealthPlugin\Shop\TaxRatesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\TaxZoneCheck;

final class ShopChecksContractTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<HealthCheckInterface>, string}>
     */
    public static function checks(): iterable
    {
        yield 'payment methods' => [PaymentMethodsCheck::class, 'shop.payment_methods'];
        yield 'shipping methods' => [ShippingMethodsCheck::class, 'shop.shipping_methods'];
        yield 'locales' => [LocalesCheck::class, 'shop.locales'];
        yield 'currencies' => [CurrenciesCheck::class, 'shop.currencies'];
        yield 'tax zone' => [TaxZoneCheck::class, 'shop.tax_zone'];
        yield 'tax rates' => [TaxRatesCheck::class, 'shop.tax_rates'];
        yield 'products without price' => [ProductsWithoutPriceCheck::class, 'shop.products_without_price'];
        yield 'products without image' => [ProductsWithoutImageCheck::class, 'shop.products_without_image'];
        yield 'products out of stock' => [ProductsOutOfStockCheck::class, 'shop.products_out_of_stock'];
        yield 'orders unshipped' => [OrdersUnshippedCheck::class, 'shop.orders_unshipped'];
        yield 'orders unpaid' => [OrdersUnpaidCheck::class, 'shop.orders_unpaid'];
        yield 'payments failed' => [PaymentsFailedCheck::class, 'shop.payments_failed'];
        yield 'carts abandoned' => [CartsAbandonedCheck::class, 'shop.carts_abandoned'];
    }

    /**
     * @param class-string<HealthCheckInterface> $class
     */
    #[DataProvider('checks')]
    public function testTheIdentifierIsAConstantOfTheShopCategory(string $class, string $identifier): void
    {
        $check = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

        self::assertSame($identifier, $check->identifier());
        self::assertSame(HealthCategory::Shop, $check->category());
    }

    public function testEveryIssueHasItsOwnProbe(): void
    {
        $identifiers = [
            ...array_map(static fn (ShopIssue $issue): string => $issue->identifier(), ShopIssue::cases()),
            ...array_map(static fn (CatalogIssue $issue): string => $issue->identifier(), CatalogIssue::cases()),
            ...array_map(static fn (StalledOrders $issue): string => $issue->identifier(), StalledOrders::cases()),
            'shop.payments_failed',
            'shop.carts_abandoned',
        ];

        self::assertSame($identifiers, array_column(iterator_to_array(self::checks(), false), 1));
    }
}
