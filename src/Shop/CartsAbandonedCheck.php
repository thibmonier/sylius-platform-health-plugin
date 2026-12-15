<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;

/**
 * A rise of the abandoned-cart rate: the rate of the last 24 hours (ending an hour ago) against the 24 hours before. With
 * fewer than 20 carts in either window the comparison means nothing, so the probe says so instead of showing a rate.
 * The thresholds are fixed (decision of the story). Integer arithmetic only, so the boundaries are exact.
 */
final readonly class CartsAbandonedCheck implements HealthCheckInterface
{
    private const MINIMUM_CARTS = 20;

    private const RISE_POINTS = 15;

    public function __construct(
        private OrderFlowReaderInterface $reader,
        private ClockInterface $clock,
    ) {
    }

    public function identifier(): string
    {
        return 'shop.carts_abandoned';
    }

    public function category(): HealthCategory
    {
        return HealthCategory::Shop;
    }

    public function run(): HealthResult
    {
        $windows = $this->reader->cartWindows($this->clock->now());
        $current = $windows->currentAbandoned + $windows->currentPlaced;
        $previous = $windows->previousAbandoned + $windows->previousPlaced;
        if ($current < self::MINIMUM_CARTS || $previous < self::MINIMUM_CARTS) {
            return HealthResult::ok(new TranslatableMessage('tmonier_platform_health.shop.carts_abandoned.too_few'));
        }

        // currentAbandoned / current - previousAbandoned / previous >= 15 %, both sides multiplied by current * previous.
        $rise = 100 * ($windows->currentAbandoned * $previous - $windows->previousAbandoned * $current);
        if ($rise < self::RISE_POINTS * $current * $previous) {
            return HealthResult::ok(new TranslatableMessage('tmonier_platform_health.shop.carts_abandoned.ok'));
        }

        $currentRate = 100 * $windows->currentAbandoned / $current;
        $previousRate = 100 * $windows->previousAbandoned / $previous;

        return HealthResult::warning(new TranslatableMessage('tmonier_platform_health.shop.carts_abandoned.rise', [
            '%previous%' => (int) round($previousRate),
            '%current%' => (int) round($currentRate),
            '%points%' => (int) round($currentRate - $previousRate),
        ]));
    }
}
