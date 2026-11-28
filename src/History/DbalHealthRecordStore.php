<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\History;

use Doctrine\DBAL\Connection;
use Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckReport;

/**
 * Through DBAL, never the entity manager, like DbalHeartbeatStore. Dates are stored in UTC.
 */
final readonly class DbalHealthRecordStore implements HealthRecordStoreInterface
{
    public const TABLE = 'tmonier_platform_health_record';

    private const DATE_FORMAT = 'Y-m-d H:i:s';

    private const IDENTIFIER_LENGTH = 64;

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function record(array $reports, \DateTimeImmutable $at): void
    {
        $recordedAt = $this->utc($at);

        $this->connection->beginTransaction();

        try {
            foreach ($reports as $report) {
                $this->insert($report, $recordedAt);
            }
            $this->connection->commit();
        } catch (\Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }
    }

    public function purgeBefore(\DateTimeImmutable $limit): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE recorded_at < :limit', ['limit' => $this->utc($limit)]);
    }

    public function since(\DateTimeImmutable $from): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT identifier, category, status, recorded_at FROM ' . self::TABLE . ' WHERE recorded_at >= :from',
            ['from' => $this->utc($from)],
        );

        return array_map(fn (array $row): HealthRecord => new HealthRecord(
            $this->text($row['identifier']),
            $this->text($row['category']),
            $this->text($row['status']),
            new \DateTimeImmutable($this->text($row['recorded_at']), new \DateTimeZone('UTC')),
        ), $rows);
    }

    private function insert(HealthCheckReport $report, string $recordedAt): void
    {
        $this->connection->insert(self::TABLE, [
            // The column holds 64 characters: a longer identifier is cut, it must not make the whole record fail.
            'identifier' => mb_substr($report->identifier, 0, self::IDENTIFIER_LENGTH),
            'category' => $report->category->value,
            'status' => $report->result->status->value,
            'recorded_at' => $recordedAt,
        ]);
    }

    private function utc(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format(self::DATE_FORMAT);
    }

    private function text(mixed $value): string
    {
        return \is_string($value) || \is_int($value) ? (string) $value : '';
    }
}
