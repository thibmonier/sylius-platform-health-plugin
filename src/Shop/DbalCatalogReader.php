<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * One SELECT per issue on the Sylius tables (names of the 2.2 and 2.3 mapping), never a COUNT: the first LIMIT + 1 enabled
 * products with the problem are taken in a derived table, then joined to the channels they are published on, so one query
 * gives the products and their channels. Standard SQL only (EXISTS, LIMIT in a derived table, LEFT JOIN), valid on MySQL,
 * MariaDB and PostgreSQL; booleans are bound, so each platform gets its own literal. Sylius has no "backorder" flag: a variant
 * is orderable when it is not tracked or has available stock (on hand minus on hold).
 */
final readonly class DbalCatalogReader implements CatalogReaderInterface
{
    /**
     * No price: no channel pricing with an amount for the channel (p.id and ch.code come from the surrounding query).
     */
    private const PRICE_MISSING = 'NOT EXISTS (SELECT 1 FROM sylius_channel_pricing cp JOIN sylius_product_variant v ON v.id = cp.product_variant_id WHERE v.product_id = p.id AND cp.channel_code = ch.code AND cp.price IS NOT NULL)';

    private const PRODUCT_CHANNELS = ' LEFT JOIN sylius_product_channels pc ON pc.product_id = p.id LEFT JOIN sylius_channel ch ON ch.id = pc.channel_id';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function affectedProducts(CatalogIssue $issue): CatalogFindings
    {
        $parameters = $this->parameters($issue);
        $rows = $this->connection->fetchAllNumeric($this->query($issue), $parameters, array_map(static fn (bool $bound): string => Types::BOOLEAN, $parameters));

        $channelsOf = [];
        foreach ($rows as $row) {
            $channelsOf[\is_scalar($row[0]) ? (string) $row[0] : ''][] = \is_string($row[1]) ? $row[1] : null;
        }
        $kept = \array_slice($channelsOf, 0, self::LIMIT);

        return new CatalogFindings(\count($kept), \count($channelsOf) > self::LIMIT, $this->perChannel($kept));
    }

    private function query(CatalogIssue $issue): string
    {
        $products = 'SELECT p.id FROM sylius_product p WHERE p.enabled = ? AND ' . $this->condition($issue) . ' ORDER BY p.id LIMIT ' . (self::LIMIT + 1);
        $channelFilter = CatalogIssue::WithoutPrice === $issue ? ' WHERE ch.id IS NOT NULL AND ' . self::PRICE_MISSING : '';

        return 'SELECT p.id, ch.name FROM (' . $products . ') p' . self::PRODUCT_CHANNELS . $channelFilter . ' ORDER BY p.id, ch.name';
    }

    private function condition(CatalogIssue $issue): string
    {
        return match ($issue) {
            CatalogIssue::WithoutPrice => 'EXISTS (SELECT 1 FROM sylius_product_channels pc JOIN sylius_channel ch ON ch.id = pc.channel_id WHERE pc.product_id = p.id AND ' . self::PRICE_MISSING . ')',
            CatalogIssue::WithoutImage => 'NOT EXISTS (SELECT 1 FROM sylius_product_image i WHERE i.owner_id = p.id)',
            CatalogIssue::OutOfStock => 'EXISTS (SELECT 1 FROM sylius_product_variant v WHERE v.product_id = p.id AND v.enabled = ?)'
                . ' AND NOT EXISTS (SELECT 1 FROM sylius_product_variant v WHERE v.product_id = p.id AND v.enabled = ? AND (v.tracked = ? OR v.on_hand - v.on_hold > 0))',
        };
    }

    /**
     * @return list<bool>
     */
    private function parameters(CatalogIssue $issue): array
    {
        return CatalogIssue::OutOfStock === $issue ? [true, true, true, false] : [true];
    }

    /**
     * @param array<string, list<string|null>> $channelsOf the channel names of each product
     *
     * @return array<string, int>
     */
    private function perChannel(array $channelsOf): array
    {
        $perChannel = [];
        foreach ($channelsOf as $names) {
            foreach ($names as $name) {
                if (null !== $name) {
                    $perChannel[$name] = ($perChannel[$name] ?? 0) + 1;
                }
            }
        }
        ksort($perChannel);

        return $perChannel;
    }
}
