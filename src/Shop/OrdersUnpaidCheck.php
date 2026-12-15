<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

final readonly class OrdersUnpaidCheck extends StalledOrdersCheck
{
    protected function issue(): StalledOrders
    {
        return StalledOrders::Unpaid;
    }
}
