<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Support;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Cache\QueryCacheProfile;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Result;
use Doctrine\DBAL\Types\Type;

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

    /**
     * @param list<mixed>|array<string, mixed> $params
     * @param mixed                            $types  untyped: DBAL 3 (Sylius 2.2) and DBAL 4 (2.3) declare it differently
     */
    public function executeQuery(string $sql, array $params = [], $types = [], ?QueryCacheProfile $qcp = null): Result
    {
        $this->statements[] = $sql;

        /** @var array<int<0, max>|string, ArrayParameterType|ParameterType|Type|string> $bound */
        $bound = $types;

        return parent::executeQuery($sql, $params, $bound, $qcp);
    }
}
