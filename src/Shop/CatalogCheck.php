<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Shop;

use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;

/**
 * One aggregated result per probe: the enabled products that cannot be bought, counted by channel, with one link to the
 * product grid. A reader that throws is the business of the runner (unknown, logged, nothing displayed).
 */
abstract readonly class CatalogCheck implements HealthCheckInterface
{
    public function __construct(
        private CatalogReaderInterface $reader,
    ) {
    }

    abstract protected function issue(): CatalogIssue;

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
        $found = $this->reader->affectedProducts($issue);
        if (0 === $found->count) {
            return HealthResult::ok(new TranslatableMessage($issue->translationPrefix() . 'ok'));
        }

        return new HealthResult(
            $issue->severity(),
            $this->summary($issue, $found),
            $this->detail($found),
            $issue->action(),
        );
    }

    private function summary(CatalogIssue $issue, CatalogFindings $found): TranslatableMessage
    {
        if ($found->beyondLimit) {
            return new TranslatableMessage($issue->translationPrefix() . 'over', ['%max%' => CatalogReaderInterface::LIMIT]);
        }

        return new TranslatableMessage($issue->translationPrefix() . 'some', ['%count%' => $found->count]);
    }

    /**
     * The channels with their count; beyond the limit the counts are partial, so only the names are given.
     */
    private function detail(CatalogFindings $found): ?TranslatableMessage
    {
        if ([] === $found->perChannel) {
            return null;
        }
        $labels = [];
        foreach ($found->perChannel as $channel => $count) {
            $labels[] = $found->beyondLimit ? (string) $channel : \sprintf('%s (%d)', $channel, $count);
        }

        return new TranslatableMessage('tmonier_platform_health.shop.channels', ['%channels%' => ChannelNames::listed($labels)]);
    }
}
