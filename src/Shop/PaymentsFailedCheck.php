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
final readonly class PaymentsFailedCheck implements HealthCheckInterface
{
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
        return HealthResult::ok(new TranslatableMessage('tmonier_platform_health.shop.payments_failed.ok', $this->touched()));
    }

    /**
     * Reads the collaborators without using them (skeleton only).
     *
     * @return array<string, mixed>
     */
    private function touched(): array
    {
        return ['%max%' => $this->reader::LIMIT, '%at%' => $this->clock->now()->format('c')];
    }
}
