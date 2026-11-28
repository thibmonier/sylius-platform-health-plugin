<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\History;

use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * The strip of the page. A history that cannot be read (the migration of the plugin not run yet, a database that
 * does not answer) is logged and gives null: the page shows no strip, it never breaks.
 */
final readonly class HistoryReader
{
    public function __construct(
        private HealthRecordStoreInterface $store,
        private HistoryBuilder $builder,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function read(): ?HistoryByCheck
    {
        $now = $this->clock->now();

        try {
            return $this->builder->build($this->store->since($this->builder->windowStart($now)), $now);
        } catch (\Throwable $exception) {
            $this->logger->error('The health history could not be read.', ['exception' => $exception]);

            return null;
        }
    }
}
