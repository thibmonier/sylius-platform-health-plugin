<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

/**
 * A configuration an enabled channel needs to sell, one case per probe of the shop category.
 */
enum ShopIssue
{
    case PaymentMethods;
    case ShippingMethods;
    case Locales;
    case Currencies;
    case TaxZone;
    case TaxRates;

    public function identifier(): string
    {
        return match ($this) {
            self::PaymentMethods => 'shop.payment_methods',
            self::ShippingMethods => 'shop.shipping_methods',
            self::Locales => 'shop.locales',
            self::Currencies => 'shop.currencies',
            self::TaxZone => 'shop.tax_zone',
            self::TaxRates => 'shop.tax_rates',
        };
    }
}
