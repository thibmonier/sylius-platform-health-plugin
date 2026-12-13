<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

final readonly class CurrenciesCheck extends ChannelConfigurationCheck
{
    protected function issue(): ShopIssue
    {
        return ShopIssue::Currencies;
    }
}
