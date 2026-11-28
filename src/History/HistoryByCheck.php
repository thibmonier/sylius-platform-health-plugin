<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\History;

/**
 * The 30 cells of every check that has a record; a check without any gets 30 empty cells.
 */
final readonly class HistoryByCheck
{
    /**
     * @param array<string, list<HistoryDay>> $byIdentifier
     * @param list<HistoryDay>                $empty
     */
    public function __construct(
        private array $byIdentifier,
        private array $empty,
    ) {
    }

    /**
     * @return list<HistoryDay>
     */
    public function of(string $identifier): array
    {
        return $this->byIdentifier[$identifier] ?? $this->empty;
    }
}
