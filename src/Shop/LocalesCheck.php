<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

final readonly class LocalesCheck extends ChannelConfigurationCheck
{
    protected function issue(): ShopIssue
    {
        return ShopIssue::Locales;
    }
}
