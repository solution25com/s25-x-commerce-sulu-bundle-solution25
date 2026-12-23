<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\EventListener;

use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\EventListener\AutoHeartbeatListener;
use Solu1\XCommerceSulu\Tests\Unit\Fixtures;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class AutoHeartbeatListenerTest extends TestCase
{
    private const KEY = 'xc_test_key_123';

    /** @var list<array{url: string, origin: string|null}> */
    private array $calls = [];

    public function testTheFirstRequestSendsTheHeartbeatThenNotAgainWithinHalfAnHour(): void
    {
        $cache = new ArrayAdapter();
        $listener = $this->listener(['shop_key' => self::KEY], $cache);

        $listener($this->event());
        $listener($this->event());
        $listener($this->event());

        self::assertCount(1, $this->calls);
        self::assertStringEndsWith('/shops/' . self::KEY . '/heartbeat', $this->calls[0]['url']);
        self::assertSame('https://shop.example', $this->calls[0]['origin']);
    }

    public function testANewShopKeySendsAtOnce(): void
    {
        $cache = new ArrayAdapter();
        ($this->listener(['shop_key' => self::KEY], $cache))($this->event());
        ($this->listener(['shop_key' => 'xc_new_key_456'], $cache))($this->event());

        self::assertCount(2, $this->calls);
        self::assertStringContainsString('xc_new_key_456', $this->calls[1]['url']);
    }

    public function testAnUnreachableXCommerceIsNotCalledOnEveryRequest(): void
    {
        $cache = new ArrayAdapter();
        $listener = $this->listener(['shop_key' => self::KEY], $cache, new MockResponse('', ['error' => 'down']));

        $listener($this->event());
        $listener($this->event());

        self::assertCount(1, $this->calls);
    }

    public function testNothingWithoutAShopKeyOrWhenSwitchedOff(): void
    {
        ($this->listener([], new ArrayAdapter()))($this->event());
        $off = ['shop_key' => self::KEY, 'webspaces' => ['shop' => ['enabled' => false]]];
        ($this->listener($off, new ArrayAdapter()))($this->event());

        self::assertSame([], $this->calls);
    }

    public function testNothingOutsideTheWebsiteOrInThePreview(): void
    {
        ($this->listener(['shop_key' => self::KEY], new ArrayAdapter(), null, 'admin'))($this->event());
        $preview = Fixtures::request(Fixtures::webspace());
        $preview->attributes->set('preview', true);
        ($this->listener(['shop_key' => self::KEY], new ArrayAdapter()))($this->event($preview));
        ($this->listener(['shop_key' => self::KEY], new ArrayAdapter()))($this->event(Fixtures::request(null)));

        self::assertSame([], $this->calls);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function listener(
        array $input,
        ArrayAdapter $cache,
        ?MockResponse $response = null,
        string $context = 'website',
    ): AutoHeartbeatListener {
        $config = Fixtures::config($input);
        $shopKeys = new ShopKeys($config);
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($response) {
            $origin = null;
            foreach ($options['headers'] ?? [] as $header) {
                if (str_starts_with(strtolower($header), 'origin: ')) {
                    $origin = substr($header, 8);
                }
            }
            $this->calls[] = ['url' => $url, 'origin' => $origin];

            return $response ?? new MockResponse('', ['http_code' => 204]);
        });
        $client = new XCommerceClient(
            $shopKeys,
            $this->createMock(WebspaceManagerInterface::class),
            'test',
            $http,
        );

        return new AutoHeartbeatListener(
            new WidgetRenderer($config, $shopKeys, $context, __FILE__),
            $shopKeys,
            $client,
            $cache,
        );
    }

    private function event(?Request $request = null): TerminateEvent
    {
        return new TerminateEvent(
            $this->createMock(HttpKernelInterface::class),
            $request ?? Fixtures::request(Fixtures::webspace()),
            new Response(),
        );
    }
}
