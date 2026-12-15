<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * One read-only SELECT per question on the core Sylius tables (names of the 2.2 and 2.3 mapping), never an entity: the
 * stalled orders are the first LIMIT + 1 rows (the exact number beyond the limit is not needed), the payments and the
 * carts are counted in one grouped query each. Standard SQL only, valid on MySQL, MariaDB and PostgreSQL. The instants
 * come from the caller (the clock is injected by the probes), the strings are Sylius state constants, never input.
 */
final readonly class DbalOrderFlowReader implements OrderFlowReaderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function stalledOrders(StalledOrders $issue, \DateTimeImmutable $placedBefore): OrderFindings
    {
        $shipping = $issue->shippingState();
        $sql = 'SELECT ch.id, ch.name FROM sylius_order o JOIN sylius_channel ch ON ch.id = o.channel_id'
            . ' WHERE o.state = ? AND o.payment_state = ?' . (null === $shipping ? '' : ' AND o.shipping_state = ?')
            . ' AND o.checkout_completed_at < ? ORDER BY o.id LIMIT ' . (self::LIMIT + 1);
        $parameters = ['new', $issue->paymentState(), ...(null === $shipping ? [] : [$shipping]), $placedBefore];
        $types = [...array_fill(0, \count($parameters) - 1, Types::STRING), Types::DATETIME_IMMUTABLE];

        $rows = $this->connection->fetchAllNumeric($sql, $parameters, $types);
        $perChannel = [];
        $channelIds = [];
        foreach (\array_slice($rows, 0, self::LIMIT) as [$id, $name]) {
            $name = \is_string($name) ? $name : '';
            $perChannel[$name] = ($perChannel[$name] ?? 0) + 1;
            $channelIds[$name] = \is_numeric($id) ? (int) $id : 0;
        }
        ksort($perChannel);

        return new OrderFindings(min(\count($rows), self::LIMIT), \count($rows) > self::LIMIT, $perChannel, $channelIds);
    }

    public function paymentOutcomes(\DateTimeImmutable $since): PaymentOutcomes
    {
        $rows = $this->connection->fetchAllNumeric(
            'SELECT ch.name, p.state, COUNT(p.id) FROM sylius_payment p'
            . ' JOIN sylius_order o ON o.id = p.order_id LEFT JOIN sylius_channel ch ON ch.id = o.channel_id'
            . ' WHERE p.state IN (?, ?) AND p.updated_at >= ? GROUP BY ch.name, p.state ORDER BY ch.name',
            ['failed', 'completed', $since],
            [Types::STRING, Types::STRING, Types::DATETIME_IMMUTABLE],
        );

        $failed = 0;
        $completed = 0;
        $failedPerChannel = [];
        foreach ($rows as [$name, $state, $count]) {
            $count = $this->integer($count);
            if ('failed' !== $state) {
                $completed += $count;

                continue;
            }
            $failed += $count;
            if (\is_string($name)) {
                $failedPerChannel[$name] = ($failedPerChannel[$name] ?? 0) + $count;
            }
        }

        return new PaymentOutcomes($failed, $completed, $failedPerChannel);
    }

    /**
     * The carts of the last 48 hours but the last hour, split at 24 hours ago: abandoned (a cart not touched for an hour,
     * a cart never updated counts from its creation) or placed (any order that left the cart state).
     */
    public function cartWindows(\DateTimeImmutable $now): CartWindows
    {
        $row = $this->connection->fetchNumeric(
            'SELECT'
            . ' SUM(CASE WHEN o.state = \'cart\' AND o.created_at >= :day AND COALESCE(o.updated_at, o.created_at) <= :idle THEN 1 ELSE 0 END),'
            . ' SUM(CASE WHEN o.state <> \'cart\' AND o.created_at >= :day THEN 1 ELSE 0 END),'
            . ' SUM(CASE WHEN o.state = \'cart\' AND o.created_at < :day AND COALESCE(o.updated_at, o.created_at) <= :idle THEN 1 ELSE 0 END),'
            . ' SUM(CASE WHEN o.state <> \'cart\' AND o.created_at < :day THEN 1 ELSE 0 END)'
            . ' FROM sylius_order o WHERE o.created_at >= :two_days AND o.created_at < :idle',
            [
                'day' => $now->sub(new \DateInterval('PT24H')),
                'idle' => $now->sub(new \DateInterval('PT1H')),
                'two_days' => $now->sub(new \DateInterval('PT48H')),
            ],
            ['day' => Types::DATETIME_IMMUTABLE, 'idle' => Types::DATETIME_IMMUTABLE, 'two_days' => Types::DATETIME_IMMUTABLE],
        );
        if (false === $row) {
            return new CartWindows();
        }

        return new CartWindows($this->integer($row[0]), $this->integer($row[1]), $this->integer($row[2]), $this->integer($row[3]));
    }

    /**
     * SUM and COUNT come back as int, string or null depending on the platform and the driver.
     */
    private function integer(mixed $value): int
    {
        return \is_numeric($value) ? (int) $value : 0;
    }
}
