<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Symfony\Component\Translation\TranslatableMessage;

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

    /**
     * The detail of a probe that counts by channel: the channels with their count; beyond the limit the counts are
     * partial, so only the names are given. Null when no channel is known.
     *
     * @param array<string, int> $perChannel
     */
    public static function detail(array $perChannel, bool $beyondLimit = false): ?TranslatableMessage
    {
        if ([] === $perChannel) {
            return null;
        }
        $labels = [];
        foreach ($perChannel as $channel => $count) {
            $labels[] = $beyondLimit ? (string) $channel : \sprintf('%s (%d)', $channel, $count);
        }

        return new TranslatableMessage('tmonier_platform_health.shop.channels', ['%channels%' => self::listed($labels)]);
    }
}
