<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

interface ShopConfigurationReaderInterface
{
    /**
     * The most channels a probe names; above it the answer says so without counting (US-300).
     */
    public const LIMIT = 500;

    /**
     * The enabled channels that lack the configuration, read by one aggregated query, never by loading entities.
     */
    public function affectedChannels(ShopIssue $issue): AffectedChannels;
}
