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
        $this->reader->affectedProducts($issue);

        return HealthResult::ok(new TranslatableMessage($issue->translationPrefix() . 'ok'));
    }
}
