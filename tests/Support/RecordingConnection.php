<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Support;

use Doctrine\DBAL\Cache\QueryCacheProfile;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;

/**
 * A connection to the same database that keeps the SQL of every query it runs.
 */
final class RecordingConnection extends Connection
{
    /** @var list<string> */
    public array $statements = [];

    public static function over(Connection $connection): self
    {
        return new self($connection->getParams(), $connection->getDriver(), $connection->getConfiguration());
    }

    public function executeQuery(string $sql, array $params = [], array $types = [], ?QueryCacheProfile $qcp = null): Result
    {
        $this->statements[] = $sql;

        return parent::executeQuery($sql, $params, $types, $qcp);
    }
}
