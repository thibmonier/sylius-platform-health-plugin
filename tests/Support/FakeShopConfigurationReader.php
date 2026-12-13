<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Support;

use Tmonier\SyliusPlatformHealthPlugin\Shop\AffectedChannels;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShopConfigurationReaderInterface;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShopIssue;

final class FakeShopConfigurationReader implements ShopConfigurationReaderInterface
{
    /** @var list<ShopIssue> */
    public array $asked = [];

    public function __construct(
        private readonly AffectedChannels $answer = new AffectedChannels(),
        private readonly ?\Throwable $failure = null,
    ) {
    }

    public function affectedChannels(ShopIssue $issue): AffectedChannels
    {
        $this->asked[] = $issue;

        if ($this->failure instanceof \Throwable) {
            throw $this->failure;
        }

        return $this->answer;
    }
}
