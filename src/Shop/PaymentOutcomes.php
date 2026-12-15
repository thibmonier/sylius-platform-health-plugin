<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

/**
 * The payments that ended in the last 24 hours: the failed and the completed ones, and the failures by channel name.
 */
final readonly class PaymentOutcomes
{
    /**
     * @param array<string, int> $failedPerChannel
     */
    public function __construct(
        public int $failed = 0,
        public int $completed = 0,
        public array $failedPerChannel = [],
    ) {
    }

    public function total(): int
    {
        return $this->failed + $this->completed;
    }
}
