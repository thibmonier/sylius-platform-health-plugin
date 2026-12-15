<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPlatformHealthPlugin\Unit\DependencyInjection;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Tmonier\SyliusPlatformHealthPlugin\DependencyInjection\Configuration;
use Tmonier\SyliusPlatformHealthPlugin\DependencyInjection\TmonierSyliusPlatformHealthExtension;

final class ConfigurationTest extends TestCase
{
    public function testTheHistoryIsKeptThirtyDaysByDefault(): void
    {
        self::assertSame(['retention_days' => 30], $this->process([])['history']);
    }

    public function testOneDayIsTheShortestRetentionAndZeroIsRefused(): void
    {
        self::assertSame(1, $this->process(['history' => ['retention_days' => 1]])['history']['retention_days']);

        $this->expectException(InvalidConfigurationException::class);
        $this->process(['history' => ['retention_days' => 0]]);
    }

    #[DataProvider('refusedRetentions')]
    public function testARetentionBelowOneDayIsRefusedAtBoot(int $days): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/retention_days/');

        $this->process(['history' => ['retention_days' => $days]]);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedRetentions(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-5];
    }

    public function testTheOrderDelaysDefaultToThreeDaysToShipAndThirtyDaysToPay(): void
    {
        self::assertSame(['unshipped_after_days' => 3, 'unpaid_after_days' => 30], $this->process([])['orders']);
    }

    #[DataProvider('orderDelays')]
    public function testAnOrderDelayOfOneDayOrMoreIsAccepted(string $option, int $days): void
    {
        self::assertSame($days, $this->process(['orders' => [$option => $days]])['orders'][$option]);
    }

    #[DataProvider('refusedOrderDelays')]
    public function testAnOrderDelayBelowOneDayIsRefusedWithAMessageThatNamesTheOption(string $option, int $days): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/tmonier_sylius_platform_health\.orders\.' . $option . '/');

        $this->process(['orders' => [$option => $days]]);
    }

    #[DataProvider('refusedOrderDelays')]
    public function testTheContainerIsNotCompiledWithAnOrderDelayBelowOneDay(string $option, int $days): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/' . $option . '/');

        (new TmonierSyliusPlatformHealthExtension())->load([['orders' => [$option => $days]]], new ContainerBuilder());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function orderDelays(): iterable
    {
        yield 'unshipped, one day' => ['unshipped_after_days', 1];
        yield 'unpaid, 60 days' => ['unpaid_after_days', 60];
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function refusedOrderDelays(): iterable
    {
        yield 'unshipped, zero' => ['unshipped_after_days', 0];
        yield 'unshipped, negative' => ['unshipped_after_days', -3];
        yield 'unpaid, zero' => ['unpaid_after_days', 0];
        yield 'unpaid, negative' => ['unpaid_after_days', -30];
    }

    public function testTheAccessRoleDefaultsToTheRoleOfEveryAdministrator(): void
    {
        self::assertSame('ROLE_ADMINISTRATION_ACCESS', $this->process([])['access']['role']);
    }

    public function testTheDedicatedRoleCanBeConfigured(): void
    {
        self::assertSame('ROLE_PLATFORM_HEALTH_VIEW', $this->process(['access' => ['role' => 'ROLE_PLATFORM_HEALTH_VIEW']])['access']['role']);
    }

    #[DataProvider('notARole')]
    public function testAValueThatIsNotARoleIsRefusedWithAClearMessage(string $value): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/ROLE_/');

        $this->process(['access' => ['role' => $value]]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notARole(): iterable
    {
        yield 'no prefix' => ['PLATFORM_HEALTH_VIEW'];
        yield 'lower case' => ['role_platform_health_view'];
        yield 'empty' => [''];
        yield 'prefix only' => ['ROLE_'];
    }

    public function testTheHttpEntryPointIsInactiveByDefault(): void
    {
        self::assertSame(['token' => null, 'detail_token' => null, 'liveness' => false, 'rate_limit' => 30], $this->process([])['http']);
    }

    public function testAnEmptyTokenMeansNotConfigured(): void
    {
        $http = $this->process(['http' => ['token' => '', 'detail_token' => '']])['http'];

        self::assertNull($http['token']);
        self::assertNull($http['detail_token']);
    }

    public function testTheTwoTokensMustDiffer(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/must be different/');

        $this->process(['http' => ['token' => 'same-fictive-value', 'detail_token' => 'same-fictive-value']]);
    }

    public function testTheRateLimitIsAtLeastOne(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['http' => ['rate_limit' => 0]]);
    }

    public function testTheDataProbesHaveOpinionatedDefaultsAndWatchNoTable(): void
    {
        $data = $this->process([])['data'];

        self::assertSame(500, $data['connection_warning_ms']);
        self::assertSame([], $data['table_growth']);
    }

    public function testNoCommandIsWatchedByDefault(): void
    {
        self::assertSame(['heartbeats' => [], 'warning_beats' => 2, 'critical_beats' => 4], $this->process([])['scheduled_tasks']);
    }

    public function testDeclaredCommandsKeepTheirExactNameAndRhythm(): void
    {
        $heartbeats = ['tmonier:feeds:generate' => '15m', 'app:demo-reset' => '1d', 'sylius:remove-expired-carts' => '1h'];

        self::assertSame($heartbeats, $this->process(['scheduled_tasks' => ['heartbeats' => $heartbeats]])['scheduled_tasks']['heartbeats']);
    }

    public function testARhythmThatIsNotAPositiveDurationIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/positive duration/');

        $this->process(['scheduled_tasks' => ['heartbeats' => ['tmonier:feeds:generate' => '15 minutes']]]);
    }

    public function testAnEmptyOrInvalidCommandNameIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/console command name/');

        $this->process(['scheduled_tasks' => ['heartbeats' => [' feeds; rm -rf' => '15m']]]);
    }

    public function testTheCriticalBeatsMustBeAboveTheWarningBeats(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/critical_beats/');

        $this->process(['scheduled_tasks' => ['warning_beats' => 3, 'critical_beats' => 3]]);
    }

    public function testTheQueueProbesHaveOpinionatedDefaults(): void
    {
        self::assertSame(
            ['pending_warning' => 100, 'oldest_warning_minutes' => 15, 'oldest_critical_minutes' => 60, 'failed_critical' => 100],
            $this->process([])['data']['messenger'],
        );
    }

    public function testTheCriticalAgeMustBeAboveTheWarningAge(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/oldest_critical_minutes/');

        $this->process(['data' => ['messenger' => ['oldest_warning_minutes' => 30, 'oldest_critical_minutes' => 30]]]);
    }

    public function testWatchedTablesKeepTheirNameAndThreshold(): void
    {
        $data = $this->process(['data' => ['table_growth' => ['tmonier_audit_log' => 100000, 'sylius_order' => 500000]]])['data'];

        self::assertSame(['tmonier_audit_log' => 100000, 'sylius_order' => 500000], $data['table_growth']);
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidData')]
    public function testInvalidDataSettingsAreRefused(array $data): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['data' => $data]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidData(): iterable
    {
        yield 'zero threshold' => [['table_growth' => ['tmonier_audit_log' => 0]]];
        yield 'table name with a quote' => [['table_growth' => ["audit'; --" => 1000]]];
        yield 'zero connection threshold' => [['connection_warning_ms' => 0]];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{access: array{role: string}, orders: array{unshipped_after_days: int, unpaid_after_days: int}, history: array{retention_days: int}, http: array{token: ?string, detail_token: ?string, liveness: bool, rate_limit: int}, data: array{connection_warning_ms: int, messenger: array<string, int>, table_growth: array<string, int>}, scheduled_tasks: array{heartbeats: array<string, string>, warning_beats: int, critical_beats: int}}
     */
    private function process(array $config): array
    {
        /** @var array{access: array{role: string}, orders: array{unshipped_after_days: int, unpaid_after_days: int}, history: array{retention_days: int}, http: array{token: ?string, detail_token: ?string, liveness: bool, rate_limit: int}, data: array{connection_warning_ms: int, messenger: array<string, int>, table_growth: array<string, int>}, scheduled_tasks: array{heartbeats: array<string, string>, warning_beats: int, critical_beats: int}} $processed */
        $processed = (new Processor())->processConfiguration(new Configuration(), [$config]);

        return $processed;
    }
}
