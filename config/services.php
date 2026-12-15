<?php

declare(strict_types=1);

use Symfony\Component\HttpKernel\Kernel;
use Tmonier\SyliusPlatformHealthPlugin\Console\HealthCheckCommand;
use Tmonier\SyliusPlatformHealthPlugin\Console\RecordCommand;
use Tmonier\SyliusPlatformHealthPlugin\History\DbalHealthRecordStore;
use Tmonier\SyliusPlatformHealthPlugin\History\HistoryBuilder;
use Tmonier\SyliusPlatformHealthPlugin\History\HistoryReader;
use Tmonier\SyliusPlatformHealthPlugin\Data\ConnectionCheck;
use Tmonier\SyliusPlatformHealthPlugin\Data\DbalConnectionPinger;
use Tmonier\SyliusPlatformHealthPlugin\Data\DbalTableRowEstimator;
use Tmonier\SyliusPlatformHealthPlugin\Data\DoctrineMigrationStatusReader;
use Tmonier\SyliusPlatformHealthPlugin\Data\OrmSchemaDriftReader;
use Tmonier\SyliusPlatformHealthPlugin\Data\PendingMigrationsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Data\SchemaDriftCheck;
use Tmonier\SyliusPlatformHealthPlugin\Data\TableGrowthCheck;
use Tmonier\SyliusPlatformHealthPlugin\Data\MessengerFailedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Data\MessengerOldestCheck;
use Tmonier\SyliusPlatformHealthPlugin\Data\MessengerPendingCheck;
use Tmonier\SyliusPlatformHealthPlugin\Data\SymfonyMessengerQueues;
use Tmonier\SyliusPlatformHealthPlugin\DependencyInjection\Compiler\MessengerTransportsPass;
use Tmonier\SyliusPlatformHealthPlugin\Environment\CachePoolCheck;
use Tmonier\SyliusPlatformHealthPlugin\Environment\WritableDirsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Environment\AppDebugCheck;
use Tmonier\SyliusPlatformHealthPlugin\ScheduledTasks\DbalHeartbeatStore;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CartsAbandonedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\DbalCatalogReader;
use Tmonier\SyliusPlatformHealthPlugin\Shop\DbalOrderFlowReader;
use Tmonier\SyliusPlatformHealthPlugin\Shop\DbalShopConfigurationReader;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ProductsOutOfStockCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ProductsWithoutImageCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ProductsWithoutPriceCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\CurrenciesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\LocalesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrdersUnpaidCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\OrdersUnshippedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentMethodsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\PaymentsFailedCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\ShippingMethodsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\TaxRatesCheck;
use Tmonier\SyliusPlatformHealthPlugin\Shop\TaxZoneCheck;
use Tmonier\SyliusPlatformHealthPlugin\ScheduledTasks\HeartbeatCheck;
use Tmonier\SyliusPlatformHealthPlugin\ScheduledTasks\HeartbeatRecorder;
use Tmonier\SyliusPlatformHealthPlugin\Environment\EndOfSupportTable;
use Tmonier\SyliusPlatformHealthPlugin\Environment\NativeOpcacheStateReader;
use Tmonier\SyliusPlatformHealthPlugin\Environment\OpcacheCheck;
use Tmonier\SyliusPlatformHealthPlugin\Environment\PhpExtensionsCheck;
use Tmonier\SyliusPlatformHealthPlugin\Environment\PhpVersionCheck;
use Tmonier\SyliusPlatformHealthPlugin\Environment\SupportAssessor;
use Tmonier\SyliusPlatformHealthPlugin\Environment\SyliusVersionCheck;
use Tmonier\SyliusPlatformHealthPlugin\Environment\SymfonyVersionCheck;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthSnapshotProvider;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Tmonier\SyliusPlatformHealthPlugin\Http\HealthEndpointController;
use Tmonier\SyliusPlatformHealthPlugin\Menu\AdminMenuListener;
use Tmonier\SyliusPlatformHealthPlugin\Controller\HealthPageController;
use Tmonier\SyliusPlatformHealthPlugin\Security\PlatformHealthVoter;
use Tmonier\SyliusPlatformHealthPlugin\Security\SafeText;
use Tmonier\SyliusPlatformHealthPlugin\Security\SensitiveValueMasker;
use Tmonier\SyliusPlatformHealthPlugin\Summary\HealthSummaryBuilder;
use Tmonier\SyliusPlatformHealthPlugin\Twig\ActionUrlExtension;
use Tmonier\SyliusPlatformHealthPlugin\Twig\Component\HealthComponent;
use Tmonier\SyliusPlatformHealthPlugin\Twig\Component\HealthDashboardComponent;
use Tmonier\SyliusPlatformHealthPlugin\Twig\SafeTextExtension;

use function Symfony\Component\DependencyInjection\Loader\Configurator\abstract_arg;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('tmonier_sylius_platform_health.runner', HealthCheckRunner::class)
        ->args([
            tagged_iterator(HealthCheckInterface::TAG),
            service('logger'),
            param('tmonier_sylius_platform_health.time_budget_ms'),
        ])
    ;

    $services->alias(HealthCheckRunner::class, 'tmonier_sylius_platform_health.runner');

    $services->set('tmonier_sylius_platform_health.snapshot_provider', HealthSnapshotProvider::class)
        ->args([
            service('tmonier_sylius_platform_health.runner'),
            service('cache.app'),
            service('clock'),
            service('logger'),
            param('tmonier_sylius_platform_health.cache_ttl'),
        ])
    ;

    $services->set('tmonier_sylius_platform_health.console.check', HealthCheckCommand::class)
        ->args([
            service('tmonier_sylius_platform_health.runner'),
            service('translator'),
            service('tmonier_sylius_platform_health.security.safe_text'),
            service('clock'),
        ])
        ->tag('console.command')
    ;

    $services->set('tmonier_sylius_platform_health.summary_builder', HealthSummaryBuilder::class);

    $services->set('tmonier_sylius_platform_health.twig.component.health', HealthComponent::class)
        ->args([
            service('tmonier_sylius_platform_health.snapshot_provider'),
            service('tmonier_sylius_platform_health.summary_builder'),
            service('tmonier_sylius_platform_health.history.reader'),
        ])
        ->tag('sylius.live_component.admin', [
            'key' => 'tmonier_platform_health:summary',
            'template' => '@TmonierSyliusPlatformHealthPlugin/admin/summary.html.twig',
        ])
    ;

    $services->set('tmonier_sylius_platform_health.twig.component.dashboard', HealthDashboardComponent::class)
        ->args([
            service('tmonier_sylius_platform_health.snapshot_provider'),
            service('tmonier_sylius_platform_health.summary_builder'),
            service('logger'),
        ])
        ->tag('sylius.live_component.admin', [
            'key' => 'tmonier_platform_health:dashboard',
            'template' => '@TmonierSyliusPlatformHealthPlugin/admin/dashboard.html.twig',
        ])
    ;

    $services->set('tmonier_sylius_platform_health.twig.action_url', ActionUrlExtension::class)
        ->args([service('router'), service('logger')])
        ->tag('twig.extension')
    ;

    $services->set('tmonier_sylius_platform_health.security.safe_text', SafeText::class)
        ->args([
            service('translator'),
            service('tmonier_sylius_platform_health.security.masker'),
            service('logger'),
        ])
    ;

    $services->set('tmonier_sylius_platform_health.twig.safe_text', SafeTextExtension::class)
        ->args([service('tmonier_sylius_platform_health.security.safe_text')])
        ->tag('twig.extension')
    ;

    $services->set('tmonier_sylius_platform_health.security.masker', SensitiveValueMasker::class)
        ->args([param('kernel.project_dir')])
    ;

    $services->set('tmonier_sylius_platform_health.security.voter', PlatformHealthVoter::class)
        ->args([service('security.role_hierarchy'), param('tmonier_sylius_platform_health.access.role')])
        ->tag('security.voter')
    ;

    $services->set('tmonier_sylius_platform_health.controller.page', HealthPageController::class)
        ->args([service('twig')])
        ->tag('controller.service_arguments')
    ;

    // US-308: the public entry point. The limiter counts in the application cache (shared between the workers of a host).
    $services->set('tmonier_sylius_platform_health.http.rate_limiter_storage', CacheStorage::class)
        ->args([service('cache.app')])
    ;

    $services->set('tmonier_sylius_platform_health.http.rate_limiter', RateLimiterFactory::class)
        ->args([
            [
                'id' => 'tmonier_platform_health_http',
                'policy' => 'fixed_window',
                'limit' => param('tmonier_sylius_platform_health.http.rate_limit'),
                'interval' => '1 minute',
            ],
            service('tmonier_sylius_platform_health.http.rate_limiter_storage'),
        ])
    ;

    $services->set('tmonier_sylius_platform_health.controller.http', HealthEndpointController::class)
        ->args([
            service('tmonier_sylius_platform_health.snapshot_provider'),
            service('tmonier_sylius_platform_health.http.rate_limiter'),
            param('tmonier_sylius_platform_health.http.token'),
            param('tmonier_sylius_platform_health.http.detail_token'),
            param('tmonier_sylius_platform_health.http.liveness'),
        ])
        ->tag('controller.service_arguments')
    ;

    $services->set('tmonier_sylius_platform_health.menu.admin', AdminMenuListener::class)
        ->args([service('security.authorization_checker')])
        ->tag('kernel.event_listener', ['event' => 'sylius.menu.admin.main'])
    ;

    // Environment probes (US-293): autoconfigured like any other probe, nothing to declare in the application.
    $services->set('tmonier_sylius_platform_health.environment.end_of_support_table', EndOfSupportTable::class);

    $services->set('tmonier_sylius_platform_health.environment.support_assessor', SupportAssessor::class)
        ->args([
            service('clock'),
            service('tmonier_sylius_platform_health.environment.end_of_support_table'),
            param('tmonier_sylius_platform_health.environment.support_warning_days'),
        ])
    ;

    $services->set('tmonier_sylius_platform_health.environment.php_version', PhpVersionCheck::class)
        ->args([
            service('tmonier_sylius_platform_health.environment.support_assessor'),
            service('tmonier_sylius_platform_health.environment.end_of_support_table'),
        ])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.environment.sylius_version', SyliusVersionCheck::class)
        ->args([
            service('tmonier_sylius_platform_health.environment.support_assessor'),
            service('tmonier_sylius_platform_health.environment.end_of_support_table'),
        ])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.environment.symfony_version', SymfonyVersionCheck::class)
        ->args([
            service('tmonier_sylius_platform_health.environment.support_assessor'),
            Kernel::VERSION,
            Kernel::END_OF_MAINTENANCE,
            Kernel::END_OF_LIFE,
        ])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.environment.php_extensions', PhpExtensionsCheck::class)
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.environment.opcache_reader', NativeOpcacheStateReader::class);

    $services->set('tmonier_sylius_platform_health.environment.opcache', OpcacheCheck::class)
        ->args([service('tmonier_sylius_platform_health.environment.opcache_reader')])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.environment.app_debug', AppDebugCheck::class)
        ->args([param('kernel.debug'), param('kernel.environment')])
        ->autoconfigure()
    ;

    // Data probes (US-294): the default Doctrine connection only; read-only, nothing to declare in the application.
    $services->set('tmonier_sylius_platform_health.data.connection_pinger', DbalConnectionPinger::class)
        ->args([service('doctrine.dbal.default_connection')])
    ;

    $services->set('tmonier_sylius_platform_health.data.connection', ConnectionCheck::class)
        ->args([
            service('tmonier_sylius_platform_health.data.connection_pinger'),
            service('clock'),
            service('logger'),
            param('tmonier_sylius_platform_health.data.connection_warning_ms'),
        ])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.data.migration_status_reader', DoctrineMigrationStatusReader::class)
        ->args([service('doctrine.migrations.dependency_factory')->nullOnInvalid()])
    ;

    $services->set('tmonier_sylius_platform_health.data.pending_migrations', PendingMigrationsCheck::class)
        ->args([service('tmonier_sylius_platform_health.data.migration_status_reader')])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.data.schema_drift_reader', OrmSchemaDriftReader::class)
        ->args([
            service('doctrine.orm.default_entity_manager')->nullOnInvalid(),
            service('doctrine.migrations.dependency_factory')->nullOnInvalid(),
        ])
    ;

    $services->set('tmonier_sylius_platform_health.data.schema_drift', SchemaDriftCheck::class)
        ->args([service('tmonier_sylius_platform_health.data.schema_drift_reader')])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.data.table_row_estimator', DbalTableRowEstimator::class)
        ->args([service('doctrine.dbal.default_connection')])
    ;

    $services->set('tmonier_sylius_platform_health.data.table_growth', TableGrowthCheck::class)
        ->args([
            service('tmonier_sylius_platform_health.data.table_row_estimator'),
            param('tmonier_sylius_platform_health.data.table_growth'),
        ])
        ->autoconfigure()
    ;

    // Queue probes (US-295): read-only, the transports are handed by MessengerTransportsPass; sync:// and in-memory:// ignored.
    $services->set(MessengerTransportsPass::QUEUES, SymfonyMessengerQueues::class)
        ->args([
            abstract_arg('receivers, set by MessengerTransportsPass'),
            [],
            [],
            service('doctrine')->nullOnInvalid(),
        ])
    ;

    $services->set('tmonier_sylius_platform_health.data.messenger_pending', MessengerPendingCheck::class)
        ->args([service(MessengerTransportsPass::QUEUES), param('tmonier_sylius_platform_health.data.messenger.pending_warning')])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.data.messenger_oldest', MessengerOldestCheck::class)
        ->args([
            service(MessengerTransportsPass::QUEUES),
            service('clock'),
            param('tmonier_sylius_platform_health.data.messenger.oldest_warning_minutes'),
            param('tmonier_sylius_platform_health.data.messenger.oldest_critical_minutes'),
        ])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.data.messenger_failed', MessengerFailedCheck::class)
        ->args([service(MessengerTransportsPass::QUEUES), param('tmonier_sylius_platform_health.data.messenger.failed_critical')])
        ->autoconfigure()
    ;

    // Environment probes of US-295: a round trip in the application cache, and the directories the application writes to.
    $services->set('tmonier_sylius_platform_health.environment.cache_pool', CachePoolCheck::class)
        ->args([service('cache.app')])
        ->autoconfigure()
    ;

    $services->set('tmonier_sylius_platform_health.environment.writable_dirs', WritableDirsCheck::class)
        ->args([[
            'var/cache' => param('kernel.cache_dir'),
            'var/log' => param('kernel.logs_dir'),
            'public/media' => param('kernel.project_dir') . '/public/media',
        ]])
        ->autoconfigure()
    ;

    // Heartbeat of the scheduled tasks (US-296): written at the end of each declared command, read by the probe only.
    $services->set('tmonier_sylius_platform_health.scheduled_tasks.heartbeat_store', DbalHeartbeatStore::class)
        ->args([service('doctrine.dbal.default_connection')])
    ;

    $services->set('tmonier_sylius_platform_health.scheduled_tasks.heartbeat_recorder', HeartbeatRecorder::class)
        ->args([
            service('tmonier_sylius_platform_health.scheduled_tasks.heartbeat_store'),
            service('clock'),
            service('logger'),
            param('tmonier_sylius_platform_health.scheduled_tasks.commands'),
        ])
        ->tag('kernel.event_subscriber')
    ;

    $services->set('tmonier_sylius_platform_health.scheduled_tasks.heartbeat', HeartbeatCheck::class)
        ->args([
            service('tmonier_sylius_platform_health.scheduled_tasks.heartbeat_store'),
            service('clock'),
            service('logger'),
            param('tmonier_sylius_platform_health.scheduled_tasks.heartbeats'),
            param('tmonier_sylius_platform_health.scheduled_tasks.warning_beats'),
            param('tmonier_sylius_platform_health.scheduled_tasks.critical_beats'),
        ])
        ->autoconfigure()
    ;

    // Shop probes (US-300): one aggregated result per probe, read by aggregated SQL on the default connection, read-only.
    $services->set('tmonier_sylius_platform_health.shop.configuration_reader', DbalShopConfigurationReader::class)
        ->args([service('doctrine.dbal.default_connection')])
    ;

    foreach ([
        'payment_methods' => PaymentMethodsCheck::class,
        'shipping_methods' => ShippingMethodsCheck::class,
        'locales' => LocalesCheck::class,
        'currencies' => CurrenciesCheck::class,
        'tax_zone' => TaxZoneCheck::class,
        'tax_rates' => TaxRatesCheck::class,
    ] as $name => $check) {
        $services->set('tmonier_sylius_platform_health.shop.' . $name, $check)
            ->args([service('tmonier_sylius_platform_health.shop.configuration_reader')])
            ->autoconfigure()
        ;
    }

    // Catalog probes (US-301): one aggregated result per probe, bounded SQL on the default connection, read-only.
    $services->set('tmonier_sylius_platform_health.shop.catalog_reader', DbalCatalogReader::class)
        ->args([service('doctrine.dbal.default_connection')])
    ;

    foreach ([
        'products_without_price' => ProductsWithoutPriceCheck::class,
        'products_without_image' => ProductsWithoutImageCheck::class,
        'products_out_of_stock' => ProductsOutOfStockCheck::class,
    ] as $name => $check) {
        $services->set('tmonier_sylius_platform_health.shop.' . $name, $check)
            ->args([service('tmonier_sylius_platform_health.shop.catalog_reader')])
            ->autoconfigure()
        ;
    }

    // Order flow probes (US-302): one aggregated result per probe, bounded read-only SQL on the default connection, the clock injected.
    $services->set('tmonier_sylius_platform_health.shop.order_flow_reader', DbalOrderFlowReader::class)
        ->args([service('doctrine.dbal.default_connection')])
    ;

    foreach ([
        'orders_unshipped' => [OrdersUnshippedCheck::class, '%tmonier_sylius_platform_health.orders.unshipped_after_days%'],
        'orders_unpaid' => [OrdersUnpaidCheck::class, '%tmonier_sylius_platform_health.orders.unpaid_after_days%'],
    ] as $name => [$check, $days]) {
        $services->set('tmonier_sylius_platform_health.shop.' . $name, $check)
            ->args([service('tmonier_sylius_platform_health.shop.order_flow_reader'), service('clock'), $days])
            ->autoconfigure()
        ;
    }

    foreach ([
        'payments_failed' => PaymentsFailedCheck::class,
        'carts_abandoned' => CartsAbandonedCheck::class,
    ] as $name => $check) {
        $services->set('tmonier_sylius_platform_health.shop.' . $name, $check)
            ->args([service('tmonier_sylius_platform_health.shop.order_flow_reader'), service('clock')])
            ->autoconfigure()
        ;
    }

    // Health history (US-309): written by tmonier:health:record, read by the page only; the commands go through DBAL.
    $services->set('tmonier_sylius_platform_health.history.store', DbalHealthRecordStore::class)
        ->args([service('doctrine.dbal.default_connection')])
    ;

    $services->set('tmonier_sylius_platform_health.history.builder', HistoryBuilder::class);

    $services->set('tmonier_sylius_platform_health.history.reader', HistoryReader::class)
        ->args([
            service('tmonier_sylius_platform_health.history.store'),
            service('tmonier_sylius_platform_health.history.builder'),
            service('clock'),
            service('logger'),
        ])
    ;

    $services->set('tmonier_sylius_platform_health.console.record', RecordCommand::class)
        ->args([
            service('tmonier_sylius_platform_health.runner'),
            service('tmonier_sylius_platform_health.history.store'),
            service('clock'),
            service('translator'),
            service('logger'),
            param('tmonier_sylius_platform_health.history.retention_days'),
        ])
        ->tag('console.command')
    ;
};
