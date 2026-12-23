<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Settings;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Settings\SecretBox;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Solu1\XCommerceSulu\Widget\ShopKeys;

final class DisconnectTest extends TestCase
{
    private const CONFIGURED = 'xc_configured_key_123';

    private Connection $db;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement(
            'CREATE TABLE xc_webspace_settings (webspace VARCHAR(64) PRIMARY KEY, shop_key_encrypted TEXT,
             shop_key_hash VARCHAR(64), plugin_secret_encrypted TEXT, widget_enabled BOOLEAN, exclude_paths TEXT,
             consent_required BOOLEAN, consent_cookie VARCHAR(100), disconnected BOOLEAN,
             updated_at DATETIME NOT NULL, updated_by VARCHAR(180))'
        );
    }

    public function testDisconnectAlsoEndsAConnectionFromTheConfiguration(): void
    {
        [$store, $keys] = $this->services();
        self::assertSame(self::CONFIGURED, $keys->keyFor('shop'), 'Connected through the configuration only.');

        self::assertTrue($store->disconnect('shop', 'admin'));

        self::assertNull($keys->keyFor('shop'));
        self::assertNull($keys->sourceFor('shop'));
        $stored = $this->db->fetchOne("SELECT disconnected FROM xc_webspace_settings WHERE webspace = 'shop'");
        self::assertSame(1, (int) $stored);
    }

    public function testDisconnectKeepsTheOtherSettings(): void
    {
        [$store, $keys] = $this->services();
        $store->save('shop', 'xc_saved_key_4567', false, ['/preview'], 'admin', true, 'cmp_chat');

        $store->disconnect('shop', 'admin');

        self::assertNull($keys->keyFor('shop'));
        self::assertNull($store->shopKey('shop'));
        self::assertFalse($store->widgetEnabled('shop'));
        self::assertSame(['/preview'], $store->excludePaths('shop'));
        self::assertTrue($store->consentRequired('shop'));
        self::assertSame('cmp_chat', $store->consentCookie('shop'));
    }

    public function testSavingANewShopKeyConnectsAgain(): void
    {
        [$store, $keys] = $this->services();
        $store->disconnect('shop', 'admin');

        $store->save('shop', null, true, [], 'admin');
        self::assertNull($keys->keyFor('shop'), 'Other settings saved: still disconnected.');

        $store->save('shop', 'xc_new_key_890123', true, [], 'admin');
        self::assertSame('xc_new_key_890123', $keys->keyFor('shop'));
    }

    public function testWithoutTheMigrationDisconnectSaysSo(): void
    {
        $this->db->executeStatement('ALTER TABLE xc_webspace_settings DROP COLUMN disconnected');
        [$store, $keys] = $this->services();

        self::assertFalse($store->disconnect('shop', 'admin'));
        self::assertSame(self::CONFIGURED, $keys->keyFor('shop'));
    }

    /**
     * @return array{SettingsStore, ShopKeys}
     */
    private function services(): array
    {
        $store = new SettingsStore($this->db, new SecretBox(null, 'app-secret'));

        return [$store, new ShopKeys(['shop_key' => self::CONFIGURED, 'webspaces' => []], $store)];
    }
}
