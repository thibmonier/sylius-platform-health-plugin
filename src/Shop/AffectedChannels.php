<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

/**
 * The enabled channels that lack a configuration: their names, at most ShopConfigurationReaderInterface::LIMIT of them,
 * and whether there were more (the exact number is then not known, on purpose).
 */
final readonly class AffectedChannels
{
    /**
     * @param list<string> $names
     */
    public function __construct(
        public array $names = [],
        public bool $beyondLimit = false,
    ) {
    }
}
