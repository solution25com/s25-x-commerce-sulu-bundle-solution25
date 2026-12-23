<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'X-Commerce: signing secret per webspace (xc_webspace_settings.plugin_secret_encrypted) '
            . 'and used request nonces (xc_plugin_nonce)';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('xc_webspace_settings')) {
            $table = $schema->getTable('xc_webspace_settings');
            if (!$table->hasColumn('plugin_secret_encrypted')) {
                $table->addColumn('plugin_secret_encrypted', Types::TEXT, ['notnull' => false]);
            }
        }

        if (!$schema->hasTable('xc_plugin_nonce')) {
            $table = $schema->createTable('xc_plugin_nonce');
            $table->addColumn('nonce_hash', Types::STRING, ['length' => 64]);
            $table->addColumn('expires_at', Types::DATETIME_IMMUTABLE);
            $table->setPrimaryKey(['nonce_hash']);
            $table->addIndex(['expires_at'], 'idx_xc_plugin_nonce_expires');
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('xc_plugin_nonce')) {
            $schema->dropTable('xc_plugin_nonce');
        }
        if ($schema->hasTable('xc_webspace_settings')) {
            $table = $schema->getTable('xc_webspace_settings');
            if ($table->hasColumn('plugin_secret_encrypted')) {
                $table->dropColumn('plugin_secret_encrypted');
            }
        }
    }
}
