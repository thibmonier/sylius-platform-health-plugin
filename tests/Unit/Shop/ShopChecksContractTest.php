<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Unit\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CurrenciesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\LocalesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentMethodsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShippingMethodsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShopIssue;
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
        $identifiers = array_map(static fn (ShopIssue $issue): string => $issue->identifier(), ShopIssue::cases());

        self::assertSame($identifiers, array_column(iterator_to_array(self::checks(), false), 1));
    }
}
