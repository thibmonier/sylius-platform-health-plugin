<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * One SELECT per issue on the Sylius tables (names of the 2.2 and 2.3 mapping), joined on indexed keys, never a COUNT:
 * LIMIT + 1 rows tell whether there are more than the limit. Standard SQL only (NOT EXISTS, LIMIT), valid on MySQL,
 * MariaDB and PostgreSQL; booleans are bound, so each platform gets its own literal.
 */
final readonly class DbalShopConfigurationReader implements ShopConfigurationReaderInterface
{
    private const SELECT = 'SELECT c.name FROM sylius_channel c WHERE c.enabled = ? AND ';

    private const ORDER = ' ORDER BY c.name, c.id LIMIT ' . (self::LIMIT + 1);

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function affectedChannels(ShopIssue $issue): AffectedChannels
    {
        $names = $this->connection->fetchFirstColumn(self::SELECT . $this->condition($issue) . self::ORDER, $this->parameters($issue), $this->types($issue));
        $names = array_map(static fn (mixed $name): string => \is_string($name) ? $name : '', $names);

        return new AffectedChannels(\array_slice($names, 0, self::LIMIT), \count($names) > self::LIMIT);
    }

    private function condition(ShopIssue $issue): string
    {
        return match ($issue) {
            ShopIssue::PaymentMethods => 'NOT EXISTS (SELECT 1 FROM sylius_payment_method_channels l JOIN sylius_payment_method m ON m.id = l.payment_method_id WHERE l.channel_id = c.id AND m.is_enabled = ?)',
            ShopIssue::ShippingMethods => 'NOT EXISTS (SELECT 1 FROM sylius_shipping_method_channels l JOIN sylius_shipping_method m ON m.id = l.shipping_method_id WHERE l.channel_id = c.id AND m.is_enabled = ? AND m.archived_at IS NULL)',
            ShopIssue::Locales => 'NOT EXISTS (SELECT 1 FROM sylius_channel_locales l WHERE l.channel_id = c.id)',
            ShopIssue::Currencies => 'NOT EXISTS (SELECT 1 FROM sylius_channel_currencies l WHERE l.channel_id = c.id)',
            ShopIssue::TaxZone => 'c.default_tax_zone_id IS NULL',
            ShopIssue::TaxRates => 'c.default_tax_zone_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM sylius_tax_rate r WHERE r.zone_id = c.default_tax_zone_id)',
        };
    }

    /**
     * @return list<bool>
     */
    private function parameters(ShopIssue $issue): array
    {
        return $this->hasEnabledMethod($issue) ? [true, true] : [true];
    }

    /**
     * @return list<string>
     */
    private function types(ShopIssue $issue): array
    {
        return array_map(static fn (bool $bound): string => Types::BOOLEAN, $this->parameters($issue));
    }

    private function hasEnabledMethod(ShopIssue $issue): bool
    {
        return ShopIssue::PaymentMethods === $issue || ShopIssue::ShippingMethods === $issue;
    }
}
