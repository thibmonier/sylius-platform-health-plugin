<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;

/**
 * One aggregated result per probe: the enabled channels that lack a configuration are named in one detail, with one link to
 * the grid. A reader that throws is the business of the runner (unknown, logged, nothing displayed).
 */
abstract readonly class ChannelConfigurationCheck implements HealthCheckInterface
{
    private const NAMED_CHANNELS = 5;

    public function __construct(
        private ShopConfigurationReaderInterface $reader,
    ) {
    }

    abstract protected function issue(): ShopIssue;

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
        $affected = $this->reader->affectedChannels($issue);
        if ([] === $affected->names) {
            return HealthResult::ok(new TranslatableMessage($issue->translationPrefix() . 'ok'));
        }

        return new HealthResult(
            $issue->severity(),
            $this->summary($issue, $affected),
            new TranslatableMessage('tmonier_platform_health.shop.channels', ['%channels%' => $this->named($affected->names)]),
            $issue->action(),
        );
    }

    private function summary(ShopIssue $issue, AffectedChannels $affected): TranslatableMessage
    {
        if ($affected->beyondLimit) {
            return new TranslatableMessage($issue->translationPrefix() . 'over', ['%max%' => ShopConfigurationReaderInterface::LIMIT]);
        }

        return new TranslatableMessage($issue->translationPrefix() . 'some', ['%count%' => \count($affected->names)]);
    }

    /**
     * @param list<string> $names
     */
    private function named(array $names): string
    {
        $listed = implode(', ', \array_slice($names, 0, self::NAMED_CHANNELS));

        return \count($names) > self::NAMED_CHANNELS ? $listed . ' …' : $listed;
    }
}
