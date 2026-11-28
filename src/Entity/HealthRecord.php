<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Entity;

/**
 * One status of one check at one time (US-309): identifier, category, status and date, never a summary (a summary can
 * quote a version or a table name). Written and read through DBAL by DbalHealthRecordStore; the mapping exists so that
 * the schema, the migration and doctrine:schema:validate agree.
 */
class HealthRecord
{
    // Assigned by Doctrine through reflection, never by the code.
    // @phpstan-ignore property.unusedType
    private ?int $id = null;

    public function __construct(
        private readonly string $identifier,
        private readonly string $category,
        private readonly string $status,
        private readonly \DateTimeImmutable $recordedAt,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function identifier(): string
    {
        return $this->identifier;
    }

    public function category(): string
    {
        return $this->category;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function recordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }
}
