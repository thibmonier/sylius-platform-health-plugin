<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

interface OrderFlowReaderInterface
{
    /**
     * The most orders a probe counts; above it the answer says so without counting (US-302).
     */
    public const LIMIT = ShopConfigurationReaderInterface::LIMIT;

    /**
     * The "new" orders in the state of the issue whose checkout was completed strictly before $placedBefore, read by one
     * bounded query, never by loading entities.
     */
    public function stalledOrders(StalledOrders $issue, \DateTimeImmutable $placedBefore): OrderFindings;

    /**
     * The payments that failed or completed since $since (by their last update).
     */
    public function paymentOutcomes(\DateTimeImmutable $since): PaymentOutcomes;

    /**
     * The carts of the two windows that end at $now minus one hour and at $now minus 24 hours.
     */
    public function cartWindows(\DateTimeImmutable $now): CartWindows;
}
