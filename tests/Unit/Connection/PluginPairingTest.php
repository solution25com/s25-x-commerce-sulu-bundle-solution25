<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Connection;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Connection\PluginSignature;
use Solu1\XCommerceSulu\Connection\SignedRequests;
use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\Controller\ToolsController;
use Solu1\XCommerceSulu\Settings\SecretBox;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Solu1\XCommerceSulu\Tests\Unit\Fixtures;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;

final class PluginPairingTest extends TestCase
{
    private const SECRET = 'test-signing-secret-0123456789abcdefghijkl';
    private const NOW = 1766390400000;
    private const NONCE = '2f1c3a4e-0000-4000-8000-000000000001';
    private const URL = 'https://shop.example/x-commerce/tools/products?query=red+shirt&limit=4';
    private const SIGNED = 'ebfedb327c554530edc8afd8a6ba5424487ef6251c5befaf765a18c066d09f93';

    public function testSignaturesMatchXCommerce(): void
    {
        self::assertSame(
            '4bd00db1670cce5585487fbcbe28cf00f78ff5c2b1152421eaf9781569f4d059',
            PluginSignature::connect(self::SECRET, '1766390400000', 'xc_key', 'https://shop.example/x-commerce/tools'),
        );
        self::assertSame(
            self::SIGNED,
            PluginSignature::request(self::SECRET, self::URL, '1766390400000', self::NONCE, 'de', 'cust-7'),
        );
    }

    public function testTheSecretIsStoredEncrypted(): void
    {
        $connection = self::database();
        $store = new SettingsStore($connection, new SecretBox(null, 'app-secret'));
        $store->save('shop', null, true, [], null, null, null, self::SECRET);

        $stored = (string) $connection->fetchOne('SELECT plugin_secret_encrypted FROM xc_webspace_settings');
        self::assertStringNotContainsString(self::SECRET, $stored);
        $reloaded = new SettingsStore($connection, new SecretBox(null, 'app-secret'));
        self::assertSame(self::SECRET, $reloaded->pluginSecret('shop'));
    }

    public function testSignedRequests(): void
    {
        $verifier = $this->verifier();

        self::assertSame('ok', $verifier->verify($this->request(), 'shop', self::NOW));
        self::assertSame('replayed', $verifier->verify($this->request(), 'shop', self::NOW));
        self::assertSame(
            'invalid',
            $verifier->verify($this->request(['X-XCommerce-Customer-Ref' => 'other']), 'shop', self::NOW),
        );
        self::assertSame('expired', $verifier->verify($this->request(), 'shop', self::NOW + 400_000));
        self::assertSame('not_paired', $verifier->verify($this->request(), 'other', self::NOW));
    }

    public function testConnectRegistersTheToolsAddress(): void
    {
        $seen = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$seen) {
            $seen = ['url' => $url, 'headers' => $options['headers'], 'body' => $options['body']];

            return new MockResponse('', ['http_code' => 204]);
        });

        $result = $this->client($http)->connect('shop', self::SECRET, 'xc_key', self::NOW);

        self::assertSame('connected', $result['status']);
        self::assertSame('https://dev.x-commerce.io/api/plugin/v1/connect', $seen['url']);
        self::assertContains(
            'X-XCommerce-Signature: ' . PluginSignature::connect(
                self::SECRET,
                (string) self::NOW,
                'xc_key',
                'https://shop.example/x-commerce/tools',
            ),
            $seen['headers'],
        );
        self::assertSame(
            ['shopKey' => 'xc_key', 'toolsUrl' => 'https://shop.example/x-commerce/tools'],
            json_decode($seen['body'], true),
        );
        $refused = $this->client(new MockHttpClient(new MockResponse('', ['http_code' => 401])));
        self::assertSame('rejected', $refused->connect('shop', self::SECRET, 'xc_key')['status']);
        self::assertSame('not_configured', $refused->connect('shop', null, 'xc_key')['status']);
    }

    public function testOnlyProductsXCommerceAcceptsAreSent(): void
    {
        $products = [
            ['id' => 'a', 'priceCents' => 1490, 'currency' => 'EUR', 'url' => 'https://shop.example/a'],
            ['id' => 'b', 'url' => 'https://shop.example/b'],
            ['id' => 'c', 'priceCents' => 990, 'currency' => 'EUR', 'url' => 'http://shop.example/c'],
        ];

        self::assertSame(['a'], array_column(ToolsController::forXCommerce($products), 'id'));
    }

    public function testTheVisitorLanguageSelectsTheWebspaceLocale(): void
    {
        $webspace = Fixtures::webspace('shop', 'Shop', ['en', 'de']);

        self::assertSame('de', ToolsController::acceptedLocale($webspace, 'de-DE'));
        self::assertSame('en', ToolsController::acceptedLocale($webspace, 'en'));
        self::assertNull(ToolsController::acceptedLocale($webspace, 'fr'));
        self::assertNull(ToolsController::acceptedLocale($webspace, ''));
    }

    private function verifier(): SignedRequests
    {
        $connection = self::database();
        $store = new SettingsStore($connection, new SecretBox(null, 'app-secret'));
        $store->save('shop', null, true, [], null, null, null, self::SECRET);

        return new SignedRequests($store, $connection);
    }

    private function client(MockHttpClient $http): XCommerceClient
    {
        $config = Fixtures::config([
            'shop_key' => 'xc_key',
            'server_api_url' => 'https://dev.x-commerce.io/api/chat/v1',
        ]);
        $manager = $this->createStub(WebspaceManagerInterface::class);
        $manager->method('findUrlByResourceLocator')->willReturn('https://shop.example/');

        return new XCommerceClient(new ShopKeys($config), $manager, 'test', $http);
    }

    /**
     * @param array<string, string> $override
     */
    private function request(array $override = []): Request
    {
        $request = Request::create(self::URL);
        $headers = $override + [
            'X-XCommerce-Timestamp' => '1766390400000',
            'X-XCommerce-Nonce' => self::NONCE,
            'X-XCommerce-Signature' => self::SIGNED,
            'Accept-Language' => 'de',
            'X-XCommerce-Customer-Ref' => 'cust-7',
        ];
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return $request;
    }

    private static function database(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement(
            'CREATE TABLE xc_webspace_settings (webspace TEXT PRIMARY KEY, shop_key_encrypted TEXT, '
            . 'shop_key_hash TEXT, widget_enabled INTEGER, exclude_paths TEXT, consent_required INTEGER, '
            . 'consent_cookie TEXT, plugin_secret_encrypted TEXT, updated_at TEXT NOT NULL, updated_by TEXT)',
        );
        $connection->executeStatement(
            'CREATE TABLE xc_plugin_nonce (nonce_hash TEXT PRIMARY KEY, expires_at TEXT NOT NULL)',
        );

        return $connection;
    }
}
