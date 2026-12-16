<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthActionLink;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;

/**
 * A wave of failed payments in the last 24 hours: a few failures among many payments is normal, so the probe needs a
 * minimum number of failures and a minimum rate of failures (failed / (failed + completed)). The thresholds are fixed
 * (decision of the story: revised if a false positive appears). Integer arithmetic only, so the boundaries are exact.
 */
final readonly class PaymentsFailedCheck implements HealthCheckInterface
{
    private const WARNING_FAILURES = 3;

    private const WARNING_PERCENT = 20;

    private const CRITICAL_FAILURES = 5;

    private const CRITICAL_PERCENT = 50;

    public function __construct(
        private OrderFlowReaderInterface $reader,
        private ClockInterface $clock,
    ) {
    }

    public function identifier(): string
    {
        return 'shop.payments_failed';
    }

    public function category(): HealthCategory
    {
        return HealthCategory::Shop;
    }

    public function run(): HealthResult
    {
        $outcomes = $this->reader->paymentOutcomes($this->clock->now()->sub(new \DateInterval('PT24H')));
        $status = $this->status($outcomes);
        if (HealthStatus::Ok === $status) {
            return HealthResult::ok(new TranslatableMessage('tmonier_platform_health.shop.payments_failed.ok'));
        }

        return new HealthResult(
            $status,
            new TranslatableMessage('tmonier_platform_health.shop.payments_failed.some', [
                '%failed%' => $outcomes->failed,
                '%total%' => $outcomes->total(),
                '%rate%' => (int) round(100 * $outcomes->failed / $outcomes->total()),
            ]),
            ChannelNames::detail($outcomes->failedPerChannel),
            new HealthActionLink('sylius_admin_payment_index', ['criteria[state]' => 'failed']),
        );
    }

    private function status(PaymentOutcomes $outcomes): HealthStatus
    {
        if ($outcomes->failed < self::WARNING_FAILURES) {
            return HealthStatus::Ok;
        }
        if ($outcomes->failed >= self::CRITICAL_FAILURES && $this->rateAtLeast($outcomes, self::CRITICAL_PERCENT)) {
            return HealthStatus::Critical;
        }

        return $this->rateAtLeast($outcomes, self::WARNING_PERCENT) ? HealthStatus::Warning : HealthStatus::Ok;
    }

    private function rateAtLeast(PaymentOutcomes $outcomes, int $percent): bool
    {
        return $outcomes->failed * 100 >= $percent * $outcomes->total();
    }
}
