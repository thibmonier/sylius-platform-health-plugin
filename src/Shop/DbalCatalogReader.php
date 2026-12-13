<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Doctrine\DBAL\Connection;

final readonly class DbalCatalogReader implements CatalogReaderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function affectedProducts(CatalogIssue $issue): CatalogFindings
    {
        $this->connection->getParams();

        return new CatalogFindings();
    }
}
