<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

/**
 * Carts created in two consecutive windows, each split into the abandoned ones (not touched for an hour) and the orders
 * placed: the window that ends an hour ago and starts 24 hours ago, then the 24 hours before it.
 */
final readonly class CartWindows
{
    public function __construct(
        public int $currentAbandoned = 0,
        public int $currentPlaced = 0,
        public int $previousAbandoned = 0,
        public int $previousPlaced = 0,
    ) {
    }
}
