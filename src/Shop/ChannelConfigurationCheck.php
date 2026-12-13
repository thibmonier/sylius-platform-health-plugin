<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;

abstract readonly class ChannelConfigurationCheck implements HealthCheckInterface
{
    public function __construct(
        private ShopConfigurationReaderInterface $reader,
    ) {
    }

    abstract protected function issue(): ShopIssue;

    final public function identifier(): string
    {
        return $this->issue()->identifier();
    }

    final public function category(): HealthCategory
    {
        return HealthCategory::Plugins;
    }

    final public function run(): HealthResult
    {
        return HealthResult::ok(new TranslatableMessage('tmonier_platform_health.result.check_failed', ['%reader%' => $this->reader::class]));
    }
}
