<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Tmonier\SyliusPlatformHealthPlugin\Health\HealthActionLink;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;

/**
 * A reason why an enabled product cannot be bought, one case per catalog probe of the shop category.
 */
enum CatalogIssue
{
    case WithoutPrice;
    case WithoutImage;
    case OutOfStock;

    public function identifier(): string
    {
        return match ($this) {
            self::WithoutPrice => 'shop.products_without_price',
            self::WithoutImage => 'shop.products_without_image',
            self::OutOfStock => 'shop.products_out_of_stock',
        };
    }

    /**
     * The prefix of the translation keys of the probe; the probe appends "ok", "some" or "over".
     */
    public function translationPrefix(): string
    {
        return match ($this) {
            self::WithoutPrice => 'tmonier_platform_health.shop.products_without_price.',
            self::WithoutImage => 'tmonier_platform_health.shop.products_without_image.',
            self::OutOfStock => 'tmonier_platform_health.shop.products_out_of_stock.',
        };
    }

    /**
     * The shop still sells its other products: a warning, never a critical.
     */
    public function severity(): HealthStatus
    {
        return HealthStatus::Warning;
    }

    /**
     * The product grid, filtered on the enabled products (the "criteria[...]" keys are the filters of the Sylius grids).
     */
    public function action(): HealthActionLink
    {
        return new HealthActionLink('sylius_admin_product_index', ['criteria[enabled]' => 'true']);
    }
}
