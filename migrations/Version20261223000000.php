<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'X-Commerce: disconnected state per webspace (xc_webspace_settings.disconnected)';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('xc_webspace_settings')) {
            $table = $schema->getTable('xc_webspace_settings');
            if (!$table->hasColumn('disconnected')) {
                $table->addColumn('disconnected', Types::BOOLEAN, ['notnull' => false]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('xc_webspace_settings')) {
            $table = $schema->getTable('xc_webspace_settings');
            if ($table->hasColumn('disconnected')) {
                $table->dropColumn('disconnected');
            }
        }
    }
}
