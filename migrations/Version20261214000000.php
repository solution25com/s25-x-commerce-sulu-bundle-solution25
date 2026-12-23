<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'X-Commerce: cookie consent settings per webspace '
            . '(xc_webspace_settings.consent_required, consent_cookie)';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('xc_webspace_settings')) {
            return;
        }

        $table = $schema->getTable('xc_webspace_settings');
        if (!$table->hasColumn('consent_required')) {
            $table->addColumn('consent_required', Types::BOOLEAN, ['notnull' => false]);
        }
        if (!$table->hasColumn('consent_cookie')) {
            $table->addColumn('consent_cookie', Types::STRING, ['length' => 100, 'notnull' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        if (!$schema->hasTable('xc_webspace_settings')) {
            return;
        }

        $table = $schema->getTable('xc_webspace_settings');
        foreach (['consent_required', 'consent_cookie'] as $column) {
            if ($table->hasColumn($column)) {
                $table->dropColumn($column);
            }
        }
    }
}
