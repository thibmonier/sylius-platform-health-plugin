<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Integration\History;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\FakeCheck;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\RecordingLogger;
use Tests\Tmonier\SyliusPlatformHealthPlugin\Support\TranslationCatalogue;
use Tmonier\SyliusPlatformHealthPlugin\Console\RecordCommand;
use Tmonier\SyliusPlatformHealthPlugin\Entity\HealthRecord;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckReport;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthSnapshot;
use Tmonier\SyliusPlatformHealthPlugin\History\DbalHealthRecordStore;
use Tmonier\SyliusPlatformHealthPlugin\History\HealthRecordStoreInterface;
use Tmonier\SyliusPlatformHealthPlugin\Migrations\Version20261128120000;

/**
 * The history on the test application: the table, the rows the command writes, the purge on the real SQL, the cache it ignores.
 */
final class HealthRecordStoreTest extends KernelTestCase
{
    private const NOW = '2026-11-28 10:00:00';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection()->executeStatement('DELETE FROM ' . DbalHealthRecordStore::TABLE);
    }

    protected function tearDown(): void
    {
        // The pages of the other tests read the history of the test application: never ours.
        self::bootKernel();
        $this->connection()->executeStatement('DELETE FROM ' . DbalHealthRecordStore::TABLE);
        parent::tearDown();
    }

    public function testTheMigrationCreatesTheTableTheMappingDescribes(): void
    {
        $entityManager = self::getContainer()->get('doctrine.orm.default_entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $platform = $this->connection()->getDatabasePlatform();

        $migrated = new \Doctrine\DBAL\Schema\Schema();
        (new Version20261128120000($this->connection(), new NullLogger()))->up($migrated);
        $mapped = (new SchemaTool($entityManager))->getSchemaFromMetadata([$entityManager->getClassMetadata(HealthRecord::class)]);

        // Same columns, primary key and index; the column order and the table options of the connection do not matter.
        self::assertSame(
            $this->definitions($platform->getCreateTableSQL($mapped->getTable(DbalHealthRecordStore::TABLE))[0]),
            $this->definitions($platform->getCreateTableSQL($migrated->getTable(DbalHealthRecordStore::TABLE))[0]),
        );
    }

    public function testTheCommandOfThePluginWritesOneRowPerCheckOfTheApplicationAndExitsZeroDespiteACriticalAndAFailingCheck(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('tmonier:health:record'));

        $exitCode = $tester->execute([]);

        self::assertSame(0, $exitCode);
        $rows = $this->rows();
        self::assertSame('critical', $rows['shop.demo']['status'] ?? null);
        self::assertSame('unknown', $rows['plugins.failing']['status'] ?? null);
        self::assertCount(1, array_unique(array_map(static fn (array $row): string => (string) \json_encode($row['recorded_at']), $rows)));
        $runner = self::getContainer()->get('tmonier_sylius_platform_health.test.runner');
        self::assertInstanceOf(HealthCheckRunner::class, $runner);
        self::assertCount(\count($runner->run()), $rows);
    }

    public function testARowHoldsTheStatusOnlyNeverASummary(): void
    {
        (new CommandTester((new Application(self::bootKernel()))->find('tmonier:health:record')))->execute([]);

        $columns = array_keys($this->connection()->createSchemaManager()->listTableColumns(DbalHealthRecordStore::TABLE));
        sort($columns);
        self::assertSame(['category', 'id', 'identifier', 'recorded_at', 'status'], $columns);
        $everything = json_encode($this->connection()->fetchAllAssociative('SELECT * FROM ' . DbalHealthRecordStore::TABLE), \JSON_THROW_ON_ERROR);
        self::assertStringContainsString('shop.demo', $everything);
        self::assertStringNotContainsString('payment method', $everything);
    }

    public function testTheRecordMeasuresWithoutTheCacheOfThePage(): void
    {
        $cache = self::getContainer()->get('cache.app');
        self::assertInstanceOf(AdapterInterface::class, $cache);
        $cache->clear();
        $poisoned = new HealthSnapshot([new HealthCheckReport('poison.cached', HealthCategory::Plugins, HealthResult::critical(new TranslatableMessage('Read from the cache')), 1.0)], new \DateTimeImmutable('2026-01-01'));
        self::assertInstanceOf(CacheInterface::class, $cache);
        $cache->get('tmonier_platform_health.snapshot', static function (ItemInterface $item) use ($poisoned): HealthSnapshot {
            $item->expiresAfter(300);

            return $poisoned;
        });

        (new CommandTester((new Application(self::bootKernel()))->find('tmonier:health:record')))->execute([]);

        self::assertArrayHasKey('shop.demo', $this->rows());
        self::assertArrayNotHasKey('poison.cached', $this->rows());
        $cache->clear();
    }

    public function testThePurgeKeepsTheRowOfThirtyDaysAndDeletesTheOneOfThirtyOneDays(): void
    {
        $this->insert('shop.day30', '2026-10-29 10:00:00');
        $this->insert('shop.day31', '2026-10-28 10:00:00');

        $exitCode = $this->commandOn($this->store(), [$this->okCheck()])->execute([]);

        self::assertSame(0, $exitCode);
        self::assertSame(['shop.day30', 'shop.recorded'], array_keys($this->rows()));
    }

    public function testAnUnreachableDatabaseWritesNoRowSaysSoAndExitsOne(): void
    {
        /** @var array<string, mixed> $params */
        $params = $this->connection()->getParams();
        $params['port'] = 1;
        unset($params['unix_socket']);
        $unreachable = new DbalHealthRecordStore(DriverManager::getConnection($params)); // @phpstan-ignore argument.type

        $tester = $this->commandOn($unreachable, [$this->okCheck()]);
        $exitCode = $tester->execute([], ['capture_stderr_separately' => true]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('relevé', $tester->getErrorOutput());
        self::assertSame([], $this->rows());
    }

    public function testTheStoreReadsTheRowsRecordedAtOrAfterTheGivenDate(): void
    {
        $this->insert('shop.before', '2026-10-29 23:59:59');
        $this->insert('shop.at', '2026-10-30 00:00:00');

        $identifiers = array_map(static fn (HealthRecord $row): string => $row->identifier(), $this->store()->since(new \DateTimeImmutable('2026-10-30 00:00:00', new \DateTimeZone('UTC'))));

        self::assertSame(['shop.at'], $identifiers);
    }

    /**
     * @param list<\Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface> $checks
     */
    private function commandOn(HealthRecordStoreInterface $store, array $checks): CommandTester
    {
        $translator = new Translator('fr');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', TranslationCatalogue::fromFile('fr'), 'fr');
        $logger = new RecordingLogger();

        return new CommandTester(new RecordCommand(new HealthCheckRunner($checks, $logger), $store, new MockClock(self::NOW, 'UTC'), $translator, $logger, 30));
    }

    private function okCheck(): FakeCheck
    {
        return new FakeCheck('shop.recorded', HealthCategory::Shop, static fn (): HealthResult => HealthResult::ok(new TranslatableMessage('Fine')));
    }

    private function insert(string $identifier, string $utcDate): void
    {
        $this->connection()->insert(DbalHealthRecordStore::TABLE, ['identifier' => $identifier, 'category' => 'shop', 'status' => 'ok', 'recorded_at' => $utcDate]);
    }

    /**
     * @return array<string, array<string, mixed>> the rows by identifier
     */
    private function rows(): array
    {
        $rows = [];
        foreach ($this->connection()->fetchAllAssociative('SELECT identifier, category, status, recorded_at FROM ' . DbalHealthRecordStore::TABLE . ' ORDER BY identifier') as $row) {
            $identifier = $row['identifier'];
            self::assertIsString($identifier);
            $rows[$identifier] = $row;
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function definitions(string $createTable): array
    {
        if (1 !== preg_match('/^CREATE TABLE \S+ \((.*)\)/s', $createTable, $match)) {
            self::fail('Not a CREATE TABLE statement: ' . $createTable);
        }
        $definitions = preg_split('/,\s(?![^(]*\))/', $match[1]) ?: [];
        sort($definitions);

        return $definitions;
    }

    private function store(): DbalHealthRecordStore
    {
        $store = self::getContainer()->get('tmonier_sylius_platform_health.test.history_store');
        self::assertInstanceOf(DbalHealthRecordStore::class, $store);

        return $store;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
