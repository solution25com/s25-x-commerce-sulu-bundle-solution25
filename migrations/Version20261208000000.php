<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'X-Commerce: settings saved in the admin (xc_webspace_settings)';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('xc_webspace_settings')) {
            return;
        }

        $table = $schema->createTable('xc_webspace_settings');
        $table->addColumn('webspace', Types::STRING, ['length' => 64]);
        $table->addColumn('shop_key_encrypted', Types::TEXT, ['notnull' => false]);
        $table->addColumn('shop_key_hash', Types::STRING, ['length' => 64, 'notnull' => false]);
        $table->addColumn('widget_enabled', Types::BOOLEAN, ['notnull' => false]);
        $table->addColumn('exclude_paths', Types::TEXT, ['notnull' => false]);
        $table->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $table->addColumn('updated_by', Types::STRING, ['length' => 180, 'notnull' => false]);
        $table->setPrimaryKey(['webspace']);
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('xc_webspace_settings')) {
            $schema->dropTable('xc_webspace_settings');
        }
    }
}
