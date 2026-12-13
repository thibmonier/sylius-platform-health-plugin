<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

/**
 * The enabled products that cannot be bought for one reason: how many (at most CatalogReaderInterface::LIMIT), on which
 * channels they are published, and whether there were more (the exact number is then not known, on purpose).
 */
final readonly class CatalogFindings
{
    /**
     * @param array<string, int> $perChannel the number of such products by channel name; partial beyond the limit
     */
    public function __construct(
        public int $count = 0,
        public bool $beyondLimit = false,
        public array $perChannel = [],
    ) {
    }
}
