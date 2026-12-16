<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

/**
 * The orders that do not move, as counts only (never a number, a customer or an amount): how many (at most
 * OrderFlowReaderInterface::LIMIT), on which channels, and whether there were more (the exact number is then not known).
 */
final readonly class OrderFindings
{
    /**
     * @param array<string, int> $perChannel the number of such orders by channel name; partial beyond the limit
     * @param array<string, int> $channelIds the identifier of each channel of $perChannel, by channel name
     */
    public function __construct(
        public int $count = 0,
        public bool $beyondLimit = false,
        public array $perChannel = [],
        public array $channelIds = [],
    ) {
    }
}
