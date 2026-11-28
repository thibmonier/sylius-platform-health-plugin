<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Summary;

use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckReport;

/**
 * Groups the reports by category. A category takes the worst status of its probes, in the order
 * critical, warning, unknown, ok: an "unknown" never counts as "critical", but it is never reported "ok" either.
 * The most severe category comes first, then the categories keep the order of the enumeration.
 */
final class HealthSummaryBuilder
{
    /**
     * @param list<HealthCheckReport> $reports
     *
     * @return list<HealthCategorySummary>
     */
    public function build(array $reports): array
    {
        $byCategory = [];
        foreach ($reports as $report) {
            $byCategory[$report->category->value][] = $report;
        }

        $summaries = [];
        foreach ($byCategory as $categoryReports) {
            $summaries[] = $this->summarize($categoryReports);
        }

        usort($summaries, fn (HealthCategorySummary $a, HealthCategorySummary $b): int => [$b->status->severity(), $this->position($a)] <=> [$a->status->severity(), $this->position($b)]);

        return $summaries;
    }

    /**
     * @param non-empty-list<HealthCheckReport> $reports
     */
    private function summarize(array $reports): HealthCategorySummary
    {
        usort($reports, fn (HealthCheckReport $a, HealthCheckReport $b): int => [$b->result->status->severity(), $a->identifier] <=> [$a->result->status->severity(), $b->identifier]);

        return new HealthCategorySummary($reports[0]->category, $reports[0]->result->status, $reports);
    }

    private function position(HealthCategorySummary $summary): int
    {
        return (int) array_search($summary->category, HealthCategory::cases(), true);
    }
}
