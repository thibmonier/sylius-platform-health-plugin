<?php

declare(strict_types=1);

namespace Tmonier\SyliusPlatformHealthPlugin\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the record table of the health history (tmonier/sylius-platform-health-plugin, US-309).';
    }

    public function up(Schema $schema): void
    {
        $record = $schema->createTable('tmonier_platform_health_record');
        $record->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $record->addColumn('identifier', Types::STRING, ['length' => 64]);
        $record->addColumn('category', Types::STRING, ['length' => 32]);
        $record->addColumn('status', Types::STRING, ['length' => 16]);
        $record->addColumn('recorded_at', Types::DATETIME_IMMUTABLE);
        $record->setPrimaryKey(['id']);
        $record->addIndex(['identifier', 'recorded_at'], 'idx_tmonier_platform_health_record_lookup');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('tmonier_platform_health_record');
    }
}
