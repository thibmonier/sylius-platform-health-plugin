<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\History;

use Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckReport;

interface HealthRecordStoreInterface
{
    /**
     * One row per report, all at the same date, all or none.
     *
     * @param list<HealthCheckReport> $reports
     */
    public function record(array $reports, \DateTimeImmutable $at): void;

    /**
     * Deletes the rows recorded strictly before the given date; returns how many.
     */
    public function purgeBefore(\DateTimeImmutable $limit): int;

    /**
     * @return list<HealthRecord> the rows recorded at or after the given date
     */
    public function since(\DateTimeImmutable $from): array;
}
