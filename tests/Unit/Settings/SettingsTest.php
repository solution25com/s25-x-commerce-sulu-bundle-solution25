<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Settings;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Settings\SecretBox;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Solu1\XCommerceSulu\Tests\Unit\Fixtures;

final class SettingsTest extends TestCase
{
    public function testConfigurationDefaultsKeepExistingSitesWorking(): void
    {
        $config = Fixtures::config();

        self::assertFalse(
            $config['consent']['required'],
            'Consent is off by default, so sites keep showing the assistant.'
        );
        self::assertSame('x-commerce-chat', $config['consent']['cookie']);
        self::assertNull($config['consent']['cmp_vendor']);
        self::assertSame(['product'], $config['products']['templates']);
        self::assertSame('EUR', $config['products']['currency']);
        self::assertSame([
            'price' => 'price',
            'sku' => 'sku',
            'stock' => 'stock',
            'description' => ['teaser', 'description'],
            'image' => 'image',
        ], $config['products']['properties']);
        self::assertSame([], $config['shop_info']['pages']);
        self::assertTrue($config['shop_info']['auto_pages']);
        self::assertTrue($config['enabled']);
    }

    public function testConsentCanBeSetPerWebspace(): void
    {
        $config = Fixtures::config([
            'consent' => ['required' => true],
            'webspaces' => ['blog' => ['consent' => ['required' => false, 'cookie' => 'cmp_chat']]],
        ]);

        self::assertTrue($config['consent']['required']);
        self::assertSame(['required' => false, 'cookie' => 'cmp_chat'], $config['webspaces']['blog']['consent']);
    }

    public function testWithoutDatabaseNothingIsSaved(): void
    {
        $store = new SettingsStore(null, new SecretBox(null, 'secret'));

        self::assertFalse($store->isAvailable());
        self::assertFalse($store->supportsConsent());
        self::assertNull($store->consentRequired('shop'));
        self::assertNull($store->consentCookie('shop'));
        self::assertNull($store->widgetEnabled('shop'));
    }

    public function testReadsSavedConsent(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn([
            'webspace' => 'shop',
            'widget_enabled' => 1,
            'consent_required' => '1',
            'consent_cookie' => ' cmp_chat ',
            'updated_at' => '2026-12-14 10:00:00',
        ]);
        $store = new SettingsStore($connection, new SecretBox(null, 'secret'));

        self::assertTrue($store->consentRequired('shop'));
        self::assertSame('cmp_chat', $store->consentCookie('shop'));
    }

    public function testRowsFromBeforeTheConsentMigrationMeanUseTheConfiguration(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn([
            'webspace' => 'shop',
            'widget_enabled' => 1,
            'updated_at' => '2026-12-08 10:00:00',
        ]);
        $store = new SettingsStore($connection, new SecretBox(null, 'secret'));

        self::assertNull($store->consentRequired('shop'));
        self::assertNull($store->consentCookie('shop'));
    }

    public function testSavesConsentOnlyWhenTheColumnsExist(): void
    {
        foreach ([true, false] as $migrated) {
            $connection = $this->createMock(Connection::class);
            $connection->method('fetchAssociative')->willReturn(false);
            $connection->method('executeQuery')->willReturnCallback(function (string $sql) use ($migrated): Result {
                if (!$migrated && str_contains($sql, 'consent_required')) {
                    throw new \RuntimeException('Unknown column consent_required');
                }

                return $this->createMock(Result::class);
            });
            $connection->method('transactional')->willReturnCallback(
                static fn (\Closure $callback) => $callback($connection)
            );
            $inserted = null;
            $connection->method('insert')->willReturnCallback(static function (
                string $table,
                array $values
            ) use (&$inserted): int {
                $inserted = $values;

                return 1;
            });

            $store = new SettingsStore($connection, new SecretBox(null, 'secret'));
            $store->save('shop', null, true, [], 'admin', true, 'cmp_chat');

            if ($migrated) {
                self::assertSame(1, $inserted['consent_required']);
                self::assertSame('cmp_chat', $inserted['consent_cookie']);
            } else {
                self::assertArrayNotHasKey('consent_required', $inserted);
            }
            self::assertSame(1, $inserted['widget_enabled']);
        }
    }
}
