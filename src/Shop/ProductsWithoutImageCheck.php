<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

final readonly class ProductsWithoutImageCheck extends CatalogCheck
{
    protected function issue(): CatalogIssue
    {
        return CatalogIssue::WithoutImage;
    }
}
