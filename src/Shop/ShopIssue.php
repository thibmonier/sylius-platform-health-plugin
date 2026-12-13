<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Tmonier\SyliusPlatformHealthPlugin\Health\HealthActionLink;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;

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

    /**
     * The prefix of the translation keys of the probe; the probe appends "ok", "some" or "over".
     */
    public function translationPrefix(): string
    {
        return match ($this) {
            self::PaymentMethods => 'tmonier_platform_health.shop.payment_methods.',
            self::ShippingMethods => 'tmonier_platform_health.shop.shipping_methods.',
            self::Locales => 'tmonier_platform_health.shop.locales.',
            self::Currencies => 'tmonier_platform_health.shop.currencies.',
            self::TaxZone => 'tmonier_platform_health.shop.tax_zone.',
            self::TaxRates => 'tmonier_platform_health.shop.tax_rates.',
        };
    }

    /**
     * A channel that cannot take an order is critical; a missing tax setting still sells, so it only warns.
     */
    public function severity(): HealthStatus
    {
        return match ($this) {
            self::TaxZone, self::TaxRates => HealthStatus::Warning,
            default => HealthStatus::Critical,
        };
    }

    /**
     * The grid where it is fixed. The "criteria[...]" keys are the filters of the Sylius grids (query string).
     */
    public function action(): HealthActionLink
    {
        return match ($this) {
            self::PaymentMethods => new HealthActionLink('sylius_admin_payment_method_index', ['criteria[enabled]' => 'false']),
            self::ShippingMethods => new HealthActionLink('sylius_admin_shipping_method_index', ['criteria[enabled]' => 'false']),
            self::Locales, self::Currencies => new HealthActionLink('sylius_admin_channel_index', ['criteria[enabled]' => 'true']),
            self::TaxZone => new HealthActionLink('sylius_admin_zone_index'),
            self::TaxRates => new HealthActionLink('sylius_admin_tax_rate_index'),
        };
    }
}
