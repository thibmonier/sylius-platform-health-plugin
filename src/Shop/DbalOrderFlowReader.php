<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Doctrine\DBAL\Connection;

/**
 * Skeleton of the red commit (US-302): answers neutrally, runs no query.
 */
final readonly class DbalOrderFlowReader implements OrderFlowReaderInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function stalledOrders(StalledOrders $issue, \DateTimeImmutable $placedBefore): OrderFindings
    {
        return new OrderFindings(min(0, $this->connection->getTransactionNestingLevel()));
    }

    public function paymentOutcomes(\DateTimeImmutable $since): PaymentOutcomes
    {
        return new PaymentOutcomes();
    }

    public function cartWindows(\DateTimeImmutable $now): CartWindows
    {
        return new CartWindows();
    }
}
