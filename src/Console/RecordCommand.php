<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Console;

use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\History\HealthRecordStoreInterface;

/**
 * The history of the checks (US-309), run by the cron of the host. It measures through the runner, never through the
 * cache shared with the page, writes one row per check (the status only), then purges the rows older than the retention.
 * A check that fails is recorded "unknown" by the runner and never changes the exit code; only a history that cannot be
 * written does (1), and then no row is written.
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
        $reports = $this->runner->run();
        $now = $this->clock->now();

        try {
            $this->store->record($reports, $now);
            $purged = $this->store->purgeBefore($now->modify(sprintf('-%d days', $this->retentionDays)));
        } catch (\Throwable $exception) {
            // The cause goes to the log only: it can quote a host, a user or a table.
            $this->logger->error('The health record could not be written.', ['exception' => $exception]);
            $stream = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
            $stream->writeln($this->translator->trans('tmonier_platform_health.console.record.failed'), OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }

        $output->writeln($this->translator->trans('tmonier_platform_health.console.record.recorded', ['%count%' => \count($reports)]), OutputInterface::OUTPUT_RAW);
        $output->writeln($this->translator->trans('tmonier_platform_health.console.record.purged', ['%count%' => $purged]), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
