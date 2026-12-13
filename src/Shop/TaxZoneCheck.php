<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

final readonly class TaxZoneCheck extends ChannelConfigurationCheck
{
    protected function issue(): ShopIssue
    {
        return ShopIssue::TaxZone;
    }
}
