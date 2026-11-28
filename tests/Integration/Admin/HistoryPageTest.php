<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Integration\Admin;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Sylius\Component\Core\Model\AdminUserInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckReport;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPlatformHealthPlugin\History\DbalHealthRecordStore;

/**
 * The page on the Sylius test application with rows of history in the database: the strip comes with the deferred results.
 */
final class HistoryPageTest extends WebTestCase
{
    private const PAGE = '/admin/platform-health';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $cache = self::getContainer()->get('cache.app');
        self::assertInstanceOf(AdapterInterface::class, $cache);
        $cache->clear();
        $this->connection()->executeStatement('DELETE FROM ' . DbalHealthRecordStore::TABLE);
    }

    protected function tearDown(): void
    {
        $this->connection()->executeStatement('DELETE FROM ' . DbalHealthRecordStore::TABLE);
        parent::tearDown();
    }

    public function testTheStripOfACheckShowsTheWorstStatusOfTodayAndNoStripIsDrawnForARemovedCheck(): void
    {
        $store = self::getContainer()->get('tmonier_sylius_platform_health.test.history_store');
        self::assertInstanceOf(DbalHealthRecordStore::class, $store);
        $now = new \DateTimeImmutable();
        $store->record([$this->report('shop.demo', 'ok'), $this->report('shop.removed', 'warning')], $now->modify('-1 minute'));
        $store->record([$this->report('shop.demo', 'critical')], $now);
        $this->client->loginUser($this->admin(), 'admin');

        $results = $this->deferredResults($this->client->request('GET', self::PAGE));

        $strip = $results->filter('[data-test-health-history="shop.demo"]');
        self::assertCount(1, $strip);
        self::assertCount(30, $strip->filter('li'));
        self::assertSame('critical', $strip->filter('li')->last()->attr('data-test-health-history-status'));
        self::assertCount(0, $results->filter('[data-test-health-history="shop.removed"]'));
        self::assertStringNotContainsString('shop.removed', (string) $this->client->getResponse()->getContent());
    }

    public function testAFirstRecordShowsTwentyNineDaysWithoutRecordAndTheCurrentDay(): void
    {
        $store = self::getContainer()->get('tmonier_sylius_platform_health.test.history_store');
        self::assertInstanceOf(DbalHealthRecordStore::class, $store);
        $store->record([$this->report('data.demo', 'ok')], new \DateTimeImmutable());
        $this->client->loginUser($this->admin(), 'admin');

        $results = $this->deferredResults($this->client->request('GET', self::PAGE));

        $strip = $results->filter('[data-test-health-history="data.demo"]');
        self::assertCount(30, $strip->filter('li'));
        self::assertSame('ok', $strip->filter('li')->last()->attr('data-test-health-history-status'));
        self::assertCount(29, $strip->filter('[data-test-health-history-status="none"]'));
    }

    private function report(string $identifier, string $status): HealthCheckReport
    {
        $result = match ($status) {
            'critical' => HealthResult::critical(new TranslatableMessage('Summary')),
            'warning' => HealthResult::warning(new TranslatableMessage('Summary')),
            default => HealthResult::ok(new TranslatableMessage('Summary')),
        };

        return new HealthCheckReport($identifier, HealthCategory::from(explode('.', $identifier)[0]), $result, 1.0);
    }

    private function deferredResults(Crawler $skeleton): Crawler
    {
        $placeholder = $skeleton->filter('[data-live-url-value]');
        self::assertCount(1, $placeholder);

        $url = (string) $placeholder->attr('data-live-url-value');
        $props = (string) $placeholder->attr('data-live-props-value');

        return $this->client->request('POST', $url, ['data' => json_encode(['props' => json_decode($props, true, flags: \JSON_THROW_ON_ERROR)], \JSON_THROW_ON_ERROR)]);
    }

    private function admin(): AdminUserInterface
    {
        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $admin = $registry->getRepository(AdminUserInterface::class)->findOneBy(['username' => 'sylius']);
        self::assertInstanceOf(AdminUserInterface::class, $admin);

        return $admin;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
