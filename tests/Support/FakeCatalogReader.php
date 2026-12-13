<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Support;

use Tmonier\SyliusPlatformHealthPlugin\Shop\CatalogFindings;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CatalogIssue;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CatalogReaderInterface;

final class FakeCatalogReader implements CatalogReaderInterface
{
    /** @var list<CatalogIssue> */
    public array $asked = [];

    public function __construct(
        private readonly CatalogFindings $answer = new CatalogFindings(),
        private readonly ?\Throwable $failure = null,
    ) {
    }

    public function affectedProducts(CatalogIssue $issue): CatalogFindings
    {
        $this->asked[] = $issue;

        if ($this->failure instanceof \Throwable) {
            throw $this->failure;
        }

        return $this->answer;
    }
}
