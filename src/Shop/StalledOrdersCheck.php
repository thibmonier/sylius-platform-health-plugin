<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;

/**
 * Skeleton of the red commit (US-302): always ok.
 */
abstract readonly class StalledOrdersCheck implements HealthCheckInterface
{
    public function __construct(
        private OrderFlowReaderInterface $reader,
        private ClockInterface $clock,
        private int $days,
    ) {
    }

    abstract protected function issue(): StalledOrders;

    final public function identifier(): string
    {
        return $this->issue()->identifier();
    }

    final public function category(): HealthCategory
    {
        return HealthCategory::Shop;
    }

    final public function run(): HealthResult
    {
        return HealthResult::ok(new TranslatableMessage($this->issue()->translationPrefix() . 'ok', ['%days%' => $this->days, '%max%' => $this->reader::LIMIT, '%at%' => $this->clock->now()->format('c')]));
    }
}
