<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Console;

use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\History\HealthRecordStoreInterface;

/**
 * The history of the checks (US-309), run by the cron of the host. It measures through the runner, never through the
 * cache shared with the page, writes one row per check (the status only), then purges the rows older than the retention.
 */
#[AsCommand(name: 'tmonier:health:record', description: 'Records the status of every platform health check and purges the history beyond its retention')]
final class RecordCommand extends Command
{
    public function __construct(
        private readonly HealthCheckRunner $runner,
        private readonly HealthRecordStoreInterface $store,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        private readonly int $retentionDays,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->logger->debug('Skeleton.', ['runner' => $this->runner::class, 'store' => $this->store::class, 'clock' => $this->clock::class, 'translator' => $this->translator::class, 'retention' => $this->retentionDays]);

        return Command::SUCCESS;
    }
}
