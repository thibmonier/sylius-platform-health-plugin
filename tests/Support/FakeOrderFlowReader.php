<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Support;

use Tmonier\SyliusPlatformHealthPlugin\Shop\CartWindows;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrderFindings;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrderFlowReaderInterface;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentOutcomes;
use Tmonier\SyliusPlatformHealthPlugin\Shop\StalledOrders;

final class FakeOrderFlowReader implements OrderFlowReaderInterface
{
    /** @var list<array{StalledOrders, \DateTimeImmutable}> */
    public array $stalledAsked = [];

    /** @var list<\DateTimeImmutable> */
    public array $paymentsAsked = [];

    /** @var list<\DateTimeImmutable> */
    public array $cartsAsked = [];

    public function __construct(
        private readonly OrderFindings $orders = new OrderFindings(),
        private readonly PaymentOutcomes $payments = new PaymentOutcomes(),
        private readonly CartWindows $carts = new CartWindows(),
        private readonly ?\Throwable $failure = null,
    ) {
    }

    public function stalledOrders(StalledOrders $issue, \DateTimeImmutable $placedBefore): OrderFindings
    {
        $this->stalledAsked[] = [$issue, $placedBefore];

        return $this->answer($this->orders);
    }

    public function paymentOutcomes(\DateTimeImmutable $since): PaymentOutcomes
    {
        $this->paymentsAsked[] = $since;

        return $this->answer($this->payments);
    }

    public function cartWindows(\DateTimeImmutable $now): CartWindows
    {
        $this->cartsAsked[] = $now;

        return $this->answer($this->carts);
    }

    /**
     * @template T of object
     *
     * @param T $answer
     *
     * @return T
     */
    private function answer(object $answer): object
    {
        if ($this->failure instanceof \Throwable) {
            throw $this->failure;
        }

        return $answer;
    }
}
