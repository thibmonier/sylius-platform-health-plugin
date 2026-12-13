<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

/**
 * The channel names a detail spells out: five at most, then an ellipsis.
 */
final class ChannelNames
{
    private const NAMED = 5;

    /**
     * @param list<string> $names
     */
    public static function listed(array $names): string
    {
        $listed = implode(', ', \array_slice($names, 0, self::NAMED));

        return \count($names) > self::NAMED ? $listed . ' …' : $listed;
    }
}
