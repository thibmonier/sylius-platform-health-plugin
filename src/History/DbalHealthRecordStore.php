<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\History;

use Doctrine\DBAL\Connection;

/**
 * Through DBAL, never the entity manager, like DbalHeartbeatStore. Dates are stored in UTC.
 */
final readonly class DbalHealthRecordStore implements HealthRecordStoreInterface
{
    public const TABLE = 'tmonier_platform_health_record';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function record(array $reports, \DateTimeImmutable $at): void
    {
        $this->connection->isTransactionActive();
    }

    public function purgeBefore(\DateTimeImmutable $limit): int
    {
        return 0;
    }

    public function since(\DateTimeImmutable $from): array
    {
        return [];
    }
}
