<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

final readonly class ShippingMethodsCheck extends ChannelConfigurationCheck
{
    protected function issue(): ShopIssue
    {
        return ShopIssue::ShippingMethods;
    }
}
