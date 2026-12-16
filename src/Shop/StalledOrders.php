<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

/**
 * An order that stopped moving, one case per order probe of the shop category that counts orders.
 */
enum StalledOrders
{
    case Unshipped;
    case Unpaid;

    public function identifier(): string
    {
        return match ($this) {
            self::Unshipped => 'shop.orders_unshipped',
            self::Unpaid => 'shop.orders_unpaid',
        };
    }

    /**
     * The prefix of the translation keys of the probe; the probe appends "ok", "some" or "over".
     */
    public function translationPrefix(): string
    {
        return match ($this) {
            self::Unshipped => 'tmonier_platform_health.shop.orders_unshipped.',
            self::Unpaid => 'tmonier_platform_health.shop.orders_unpaid.',
        };
    }

    public function paymentState(): string
    {
        return match ($this) {
            self::Unshipped => 'paid',
            self::Unpaid => 'awaiting_payment',
        };
    }

    /**
     * The shipping state the order must be in, or null when it does not matter (an unpaid order is not ready to ship).
     */
    public function shippingState(): ?string
    {
        return match ($this) {
            self::Unshipped => 'ready',
            self::Unpaid => null,
        };
    }
}
