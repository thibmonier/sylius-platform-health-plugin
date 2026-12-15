<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthActionLink;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;

/**
 * One aggregated result per probe: the new orders that stopped moving for more than the configured number of days, counted
 * by channel, with one link to the order grid. A reader that throws is the business of the runner (unknown, logged,
 * nothing displayed).
 */
abstract readonly class StalledOrdersCheck implements HealthCheckInterface
{
    public function __construct(
        private OrderFlowReaderInterface $reader,
        private ClockInterface $clock,
        private int $days,
    ) {
    }

    abstract protected function issue(): StalledOrders;

    final public function identifier(): string
    {
        return $this->issue()->identifier();
    }

    final public function category(): HealthCategory
    {
        return HealthCategory::Shop;
    }

    final public function run(): HealthResult
    {
        $issue = $this->issue();
        $found = $this->reader->stalledOrders($issue, $this->clock->now()->sub(new \DateInterval('P' . $this->days . 'D')));
        if (0 === $found->count) {
            return HealthResult::ok(new TranslatableMessage($issue->translationPrefix() . 'ok', ['%days%' => $this->days]));
        }

        return HealthResult::warning(
            $this->summary($issue, $found),
            ChannelNames::detail($found->perChannel, $found->beyondLimit),
            $this->action($found),
        );
    }

    private function summary(StalledOrders $issue, OrderFindings $found): TranslatableMessage
    {
        if ($found->beyondLimit) {
            return new TranslatableMessage($issue->translationPrefix() . 'over', ['%max%' => OrderFlowReaderInterface::LIMIT, '%days%' => $this->days]);
        }

        return new TranslatableMessage($issue->translationPrefix() . 'some', ['%count%' => $found->count, '%days%' => $this->days]);
    }

    /**
     * The order grid on the "new" orders; narrowed to the channel when it is the only one concerned (and the list is
     * complete). The grid has no filter on the payment or shipping state: the summary says the rest.
     */
    private function action(OrderFindings $found): HealthActionLink
    {
        $parameters = ['criteria[state]' => 'new'];
        if (!$found->beyondLimit && 1 === \count($found->channelIds)) {
            $parameters['criteria[channel]'] = array_values($found->channelIds)[0];
        }

        return new HealthActionLink('sylius_admin_order_index', $parameters);
    }
}
