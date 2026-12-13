<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

final readonly class ProductsOutOfStockCheck extends CatalogCheck
{
    protected function issue(): CatalogIssue
    {
        return CatalogIssue::OutOfStock;
    }
}
