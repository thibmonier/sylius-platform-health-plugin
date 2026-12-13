<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

interface CatalogReaderInterface
{
    /**
     * The most products a probe counts; above it the answer says so without counting (US-301).
     */
    public const LIMIT = ShopConfigurationReaderInterface::LIMIT;

    /**
     * The enabled products that have the problem, read by one bounded query, never by loading entities.
     */
    public function affectedProducts(CatalogIssue $issue): CatalogFindings;
}
