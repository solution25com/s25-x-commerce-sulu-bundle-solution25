<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solu1\XCommerceSulu\Connection\Capabilities;
use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Controller\ToolsController;
use Solu1\XCommerceSulu\Lead\LeadMailer;
use Solu1\XCommerceSulu\Lead\LeadService;
use Solu1\XCommerceSulu\Lead\LeadSubmittedEvent;
use Solu1\XCommerceSulu\Shop\ProductCatalog;
use Solu1\XCommerceSulu\Shop\ProductPageRepository;
use Solu1\XCommerceSulu\Shop\ShopInfo;
use Solu1\XCommerceSulu\Tests\Unit\Fixtures;
use Solu1\XCommerceSulu\Tool\ArgumentValidator;
use Solu1\XCommerceSulu\Tool\ToolContextFactory;
use Solu1\XCommerceSulu\Tool\ToolRegistry;
use Solu1\XCommerceSulu\Tool\Tools\ContactFormSubmitTool;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Sulu\Component\Webspace\Manager\WebspaceCollection;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class ToolsControllerTest extends TestCase
{
    /** @var list<LeadSubmittedEvent> */
    private array $leads = [];

    public function testNotFoundWithoutShopKeyOrWebspace(): void
    {
        $response = $this->controller(['shop_key' => null])->products(Fixtures::request(Fixtures::webspace()));
        self::assertSame(404, $response->getStatusCode());
        self::assertSame(
            ['error' => 'not_enabled', 'message' => 'The assistant is not enabled on this site.'],
            self::json($response)
        );

        self::assertSame(404, $this->controller()->shopInfo(Fixtures::request(null))->getStatusCode());
        $switchedOff = $this->controller(['webspaces' => ['shop' => ['enabled' => false]]]);
        self::assertSame(404, $switchedOff->contact($this->post([]))->getStatusCode());
    }

    public function testProductsAreNeverCached(): void
    {
        $request = Fixtures::request(Fixtures::webspace(), 'en', '/x-commerce/tools/products?query=decaf&limit=2');
        $response = $this->controller()->products($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['query' => 'decaf', 'products' => []], self::json($response));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function testShopInfoWithoutTheSiteInfoTool(): void
    {
        $info = self::json($this->controller()->shopInfo(Fixtures::request(Fixtures::webspace())));

        self::assertSame('Bean & Brew', $info['shopName']);
        self::assertSame('sulu', $info['platform']);
    }

    public function testContactValidationErrorsUseTheFormFieldNames(): void
    {
        $response = $this->controller()->contact($this->post([
            'name' => '',
            'email' => 'nope',
            'message' => '',
            'subject' => str_repeat('s', 300),
            'privacy' => true,
        ]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('invalid', self::json($response)['error']);
        self::assertEqualsCanonicalizing(['name', 'email', 'message'], self::json($response)['fields']);
        self::assertSame([], $this->leads);
    }

    public function testContactGoesThroughTheLeadFlow(): void
    {
        $response = $this->controller()->contact($this->post([
            'name' => 'Ada',
            'email' => 'ada@example.com',
            'phone' => '+49 1',
            'message' => 'Wholesale?',
            'subject' => 'Wholesale order',
            'privacy' => true,
        ]));

        self::assertSame(204, $response->getStatusCode(), (string) $response->getContent());
        $reference = (string) $response->headers->get('X-Contact-Reference');
        self::assertMatchesRegularExpression('/^XC-[0-9A-F]{8}$/', $reference);
        self::assertCount(1, $this->leads);
        $lead = $this->leads[0]->lead;
        self::assertSame([
            'Ada',
            'ada@example.com',
            '+49 1',
            'Wholesale?',
            'Wholesale order',
            'https://shop.example/coffee',
            'assistant:widget',
            'shop',
        ], [
            $lead->name,
            $lead->email,
            $lead->phone,
            $lead->message,
            $lead->topic,
            $lead->pageUrl,
            $lead->source,
            $lead->webspaceKey,
        ]);
    }

    public function testContactNeedsTheVisitorsAgreement(): void
    {
        foreach ([[], ['privacy' => false], ['privacy' => 'true']] as $agreement) {
            $response = $this->controller()->contact($this->post(
                ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hi'] + $agreement,
            ));

            self::assertSame(422, $response->getStatusCode());
            self::assertSame(['privacy'], self::json($response)['fields']);
        }
        self::assertSame([], $this->leads);
    }

    public function testWrongInputIsRefusedWith400(): void
    {
        $controller = $this->controller();
        $list = Fixtures::request(Fixtures::webspace(), 'en', '/x-commerce/tools/products?query[]=x');
        $limit = Fixtures::request(Fixtures::webspace(), 'en', '/x-commerce/tools/products?limit=50');

        foreach ([$list, $limit] as $request) {
            $response = $controller->products($request);
            self::assertSame(400, $response->getStatusCode(), (string) $response->getContent());
            self::assertSame('invalid_input', self::json($response)['error']);
        }

        $name = $this->controller()->contact($this->post(['name' => ['x'], 'privacy' => true]));
        self::assertSame(400, $name->getStatusCode());
        self::assertSame([], $this->leads);
    }

    public function testActionsSwitchedOffInXCommerceAreRefused(): void
    {
        $controller = $this->controller([], $this->capabilities(['findProducts' => true, 'contactForm' => false]));

        $contact = $controller->contact(
            $this->post(['name' => 'Ada', 'email' => 'ada@example.com', 'privacy' => true]),
        );
        self::assertSame(403, $contact->getStatusCode());
        self::assertSame('not_allowed', self::json($contact)['error']);
        self::assertSame([], $this->leads);

        $products = $controller->products(Fixtures::request(Fixtures::webspace(), 'en', '/x-commerce/tools/products'));
        self::assertSame(200, $products->getStatusCode());
    }

    public function testEverythingIsRefusedWhenXCommerceDoesNotAnswer(): void
    {
        $controller = $this->controller([], $this->capabilities(null));

        $response = $controller->products(Fixtures::request(Fixtures::webspace(), 'en', '/x-commerce/tools/products'));
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('assistant_unavailable', self::json($response)['error']);
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
    }

    public function testContactNeedsJson(): void
    {
        $request = $this->post(['name' => 'Ada']);
        $request->headers->set('Content-Type', 'application/x-www-form-urlencoded');

        self::assertSame(415, $this->controller()->contact($request)->getStatusCode());
    }

    public function testContactOnADisabledSiteIsNotFoundEvenWithoutJson(): void
    {
        $request = $this->post(['name' => 'Ada']);
        $request->headers->set('Content-Type', 'text/plain');
        $switchedOff = $this->controller(['webspaces' => ['shop' => ['enabled' => false]]]);

        self::assertSame(404, $switchedOff->contact($request)->getStatusCode());
    }

    public function testJsonMediaTypes(): void
    {
        self::assertTrue(ToolsController::isJson('application/json'));
        self::assertTrue(ToolsController::isJson('Application/JSON; charset=UTF-8'));
        self::assertTrue(ToolsController::isJson('application/ld+json'));
        self::assertFalse(ToolsController::isJson('application/notjson'));
        self::assertFalse(ToolsController::isJson('application/jsonp'));
        self::assertFalse(ToolsController::isJson('text/plain'));
        self::assertFalse(ToolsController::isJson(null));
    }

    public function testContactSwitchedOff(): void
    {
        $controller = $this->controller(['tools' => ['disabled' => ['contact_form_submit']]]);
        self::assertSame(404, $controller->contact($this->post(['name' => 'Ada']))->getStatusCode());
    }

    /**
     * @param array<string, mixed> $input
     */
    private function controller(array $input = [], ?Capabilities $capabilities = null): ToolsController
    {
        $config = Fixtures::config($input + ['shop_key' => 'xc_test_key_123']);
        $webspace = Fixtures::webspace();
        $manager = $this->createMock(WebspaceManagerInterface::class);
        $manager->method('getWebspaceCollection')->willReturn(new WebspaceCollection(['shop' => $webspace]));
        $manager->method('findWebspaceByKey')->willReturn($webspace);

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(LeadSubmittedEvent::class, function (LeadSubmittedEvent $event): void {
            $this->leads[] = $event;
            $event->markHandled('test');
        });
        $dispatcher->addListener(LeadSubmittedEvent::class, static function (): void {
        });
        $leads = new LeadService($dispatcher, new LeadMailer($config));

        $content = $this->createMock(ContentIndex::class);
        $content->method('isAvailable')->willReturn(true);
        $content->method('documents')->willReturn([]);
        $pages = $this->createMock(ProductPageRepository::class);
        $pages->method('isAvailable')->willReturn(true);
        $pages->method('livePages')->willReturn([]);
        $catalog = new ProductCatalog($content, $pages, $config);

        return new ToolsController(
            new WidgetRenderer($config, new ShopKeys($config), 'website', __FILE__),
            new ToolContextFactory($manager, $config),
            new ToolRegistry(
                [new ContactFormSubmitTool($leads)],
                new ArgumentValidator(),
                $config['tools']['disabled']
            ),
            $catalog,
            new ShopInfo($content, $catalog, $pages, $config),
            new NullLogger(),
            null,
            $capabilities,
        );
    }

    /**
     * @param array<string, bool>|null $published null: X-Commerce does not answer
     */
    private function capabilities(?array $published): Capabilities
    {
        $config = Fixtures::config(['shop_key' => 'xc_test_key_123']);
        $manager = $this->createMock(WebspaceManagerInterface::class);
        $manager->method('findUrlByResourceLocator')->willReturn('https://shop.example/');
        $manager->method('findWebspaceByKey')->willReturn(Fixtures::webspace());
        $shopKeys = new ShopKeys($config);
        $http = new MockHttpClient(static fn () => null === $published
            ? new MockResponse('', ['http_code' => 503])
            : new MockResponse(
                json_encode(['capabilities' => $published], \JSON_THROW_ON_ERROR),
                ['http_code' => 200],
            ));

        $client = new XCommerceClient($shopKeys, $manager, 'test', $http);

        return new Capabilities($shopKeys, $client, new ArrayAdapter(), $http);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(array $body): Request
    {
        $request = Fixtures::request(Fixtures::webspace(), 'en', '/x-commerce/tools/contact');
        $request->setMethod('POST');
        $request->headers->set('Content-Type', 'application/json');
        $request->headers->set('Referer', 'https://shop.example/coffee');
        $request->initialize(
            $request->query->all(),
            [],
            $request->attributes->all(),
            [],
            [],
            $request->server->all(),
            json_encode($body)
        );
        $request->headers->set('Content-Type', 'application/json');
        $request->headers->set('Referer', 'https://shop.example/coffee');

        return $request;
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(JsonResponse $response): array
    {
        return json_decode((string) $response->getContent(), true);
    }
}
