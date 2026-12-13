<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Doctrine\DBAL\Connection;

final readonly class DbalShopConfigurationReader implements ShopConfigurationReaderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function affectedChannels(ShopIssue $issue): AffectedChannels
    {
        $this->connection->getDatabasePlatform();

        return new AffectedChannels();
    }
}
