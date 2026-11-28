<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Support;

use Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord;
use Tmonier\SyliusPlatformHealthPlugin\History\HealthRecordStoreInterface;

/**
 * The store in memory: what the command asks it to write and to purge, or the failure of a database that does not answer.
 */
final class FakeRecordStore implements HealthRecordStoreInterface
{
    /** @var list<HealthRecord> */
    public array $rows = [];

    public ?\DateTimeImmutable $purgedBefore = null;

    public function __construct(
        private readonly int $purged = 0,
        private readonly bool $unreachable = false,
    ) {
    }

    public function record(array $reports, \DateTimeImmutable $at): void
    {
        if ($this->unreachable) {
            throw new \RuntimeException('SQLSTATE[HY000] [2002] Connection refused (mysql://root:hunter2@db.internal)');
        }

        foreach ($reports as $report) {
            $this->rows[] = new HealthRecord($report->identifier, $report->category->value, $report->result->status->value, $at);
        }
    }

    public function purgeBefore(\DateTimeImmutable $limit): int
    {
        $this->purgedBefore = $limit;

        return $this->purged;
    }

    public function since(\DateTimeImmutable $from): array
    {
        if ($this->unreachable) {
            throw new \RuntimeException('SQLSTATE[42S02]: Base table or view not found: 1146 Table \'shop.tmonier_platform_health_record\' doesn\'t exist');
        }

        return array_values(array_filter($this->rows, static fn (HealthRecord $row): bool => $row->recordedAt() >= $from));
    }
}
