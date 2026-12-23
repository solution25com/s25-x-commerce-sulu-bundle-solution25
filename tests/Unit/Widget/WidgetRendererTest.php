<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Widget;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Lead\LeadMailer;
use Solu1\XCommerceSulu\Lead\LeadService;
use Solu1\XCommerceSulu\Settings\SecretBox;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Solu1\XCommerceSulu\Tests\Unit\Fixtures;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Component\Webspace\Security;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Page\Domain\Model\Page;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class WidgetRendererTest extends TestCase
{
    private const BASE = ['shop_key' => 'xc_test_key_123', 'leads' => ['recipient' => 'leads@example.com']];

    public function testRendersTheNewAttributesWithoutConsentByDefault(): void
    {
        $attributes = $this->attributes($this->renderer(self::BASE));

        self::assertSame('xc_test_key_123', $attributes['data-shop-key']);
        self::assertArrayNotHasKey('data-consent-cookie', $attributes);
        self::assertSame('/x-commerce/tools', $attributes['data-tools']);
        self::assertSame('contact', $attributes['data-tool-features']);
        self::assertArrayHasKey('data-solu1-x-commerce', $attributes);
        self::assertArrayNotHasKey('data-public-page', $attributes, 'Not a Sulu page: only the site address is sent.');
        self::assertArrayNotHasKey('data-context', $attributes, 'Nothing about the visitor or site context is sent.');
    }

    public function testPublicPageFlagOnlyOnPublishedOpenSuluContent(): void
    {
        $renderer = $this->renderer(self::BASE + ['exclude_paths' => ['/internal']]);

        self::assertSame('1', $this->attributes($renderer, $this->pageRequest('/about'))['data-public-page'] ?? null);
        self::assertArrayNotHasKey(
            'data-public-page',
            $this->attributes($renderer, $this->pageRequest('/internal/plans')),
            'Excluded pages never send their path.'
        );
        self::assertArrayNotHasKey(
            'data-public-page',
            $this->attributes($renderer, $this->pageRequest('/about', DimensionContentInterface::STAGE_DRAFT))
        );
    }

    public function testWithWebsiteSecurityOnlyPagesWithoutPermissionsArePublic(): void
    {
        $security = new Security();
        $security->setSystem('website');
        $security->setPermissionCheck(true);
        $webspace = Fixtures::webspace();
        $webspace->setSecurity($security);

        $accessControl = $this->createMock(AccessControlManagerInterface::class);
        $accessControl->method('getPermissions')->willReturnCallback(
            static fn (string $type, string $id): array => 'restricted' === $id ? [5 => ['view' => true]] : []
        );
        $renderer = $this->renderer(self::BASE, null, null, $accessControl);

        $open = $this->attributes($renderer, $this->pageRequest('/about', 'live', 'open', $webspace));
        $restricted = $this->attributes($renderer, $this->pageRequest('/members', 'live', 'restricted', $webspace));

        self::assertSame('1', $open['data-public-page'] ?? null);
        self::assertArrayNotHasKey('data-public-page', $restricted);
    }

    public function testConsentCookieWhenConsentIsRequired(): void
    {
        $attributes = $this->attributes($this->renderer(self::BASE + ['consent' => ['required' => true]]));
        self::assertSame('x-commerce-chat', $attributes['data-consent-cookie']);

        $webspaceConsent = ['required' => true, 'cookie' => 'cmp_chat'];
        $attributes = $this->attributes(
            $this->renderer(self::BASE + ['webspaces' => ['shop' => ['consent' => $webspaceConsent]]])
        );
        self::assertSame('cmp_chat', $attributes['data-consent-cookie']);
    }

    public function testSavedConsentWinsOverTheConfiguration(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn([
            'webspace' => 'shop',
            'widget_enabled' => 1,
            'consent_required' => 1,
            'consent_cookie' => 'saved_cookie',
            'updated_at' => 'now',
        ]);
        $settings = new SettingsStore($connection, new SecretBox(null, 'secret'));

        $renderer = $this->renderer(self::BASE + ['consent' => ['required' => false]], $settings);

        self::assertSame(
            ['required' => true, 'cookie' => 'saved_cookie', 'source' => 'admin'],
            $renderer->consent('shop')
        );
        self::assertSame('saved_cookie', $this->attributes($renderer)['data-consent-cookie']);
    }

    public function testNoToolAttributesWithoutAWayToDeliverContactRequests(): void
    {
        $configs = [
            ['shop_key' => 'xc_test_key_123'],
            self::BASE + ['tools' => ['disabled' => ['contact_form_submit']]],
        ];
        foreach ($configs as $config) {
            $attributes = $this->attributes($this->renderer($config));
            self::assertArrayNotHasKey('data-tools', $attributes);
            self::assertArrayNotHasKey('data-tool-features', $attributes);
        }
    }

    public function testNoToolsWhenTheRoutesAreNotImported(): void
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willThrowException(
            new \Symfony\Component\Routing\Exception\RouteNotFoundException()
        );

        self::assertArrayNotHasKey('data-tools', $this->attributes($this->renderer(self::BASE, null, $urls)));
    }

    public function testContextIsTheSameForEveryVisitor(): void
    {
        $renderer = $this->renderer(self::BASE);
        $first = $renderer->render(Fixtures::request(Fixtures::webspace(), 'en', '/coffee?utm=1'));
        $request = Fixtures::request(Fixtures::webspace(), 'en', '/coffee?utm=1');
        $request->cookies->set('PHPSESSID', 'abc');
        $request->headers->set('Authorization', 'Bearer x');

        self::assertSame($first, $renderer->render($request));
        self::assertStringNotContainsString('abc', (string) $first);
    }

    public function testInactiveWithoutKeyOrWhenSwitchedOff(): void
    {
        self::assertFalse($this->renderer([])->isActive('shop'));
        self::assertNull($this->renderer([])->render(Fixtures::request(Fixtures::webspace())));
        $switchedOff = $this->renderer(self::BASE + ['webspaces' => ['shop' => ['enabled' => false]]]);
        self::assertFalse($switchedOff->isActive('shop'));
        self::assertTrue($this->renderer(self::BASE)->isActive('shop'));
        self::assertFalse($this->renderer(self::BASE)->isActive(null));
    }

    /**
     * @param array<string, mixed> $input
     */
    private function renderer(
        array $input,
        ?SettingsStore $settings = null,
        ?UrlGeneratorInterface $urls = null,
        ?AccessControlManagerInterface $accessControl = null,
    ): WidgetRenderer {
        $config = Fixtures::config($input);
        if (null === $urls) {
            $urls = $this->createMock(UrlGeneratorInterface::class);
            $urls->method('generate')->willReturnMap([
                [WidgetRenderer::TOOLS_ROUTE, [], UrlGeneratorInterface::ABSOLUTE_PATH, '/x-commerce/tools/products'],
            ]);
        }
        $leads = new LeadService(
            new EventDispatcher(),
            new LeadMailer($config, $this->createMock(MailerInterface::class))
        );

        return new WidgetRenderer(
            $config,
            new ShopKeys($config, $settings),
            'website',
            __FILE__,
            $settings,
            $urls,
            $leads,
            new ContentIndex(null, null, null, 'test', $config, $settings),
            $accessControl,
        );
    }

    private function pageRequest(
        string $path,
        string $stage = DimensionContentInterface::STAGE_LIVE,
        string $uuid = 'page-1',
        ?\Sulu\Component\Webspace\Webspace $webspace = null,
    ): Request {
        $page = $this->createMock(Page::class);
        $page->method('getUuid')->willReturn($uuid);
        $object = $this->createMock(DimensionContentInterface::class);
        $object->method('getStage')->willReturn($stage);
        $object->method('getLocale')->willReturn('en');
        $object->method('getResource')->willReturn($page);

        $request = Fixtures::request($webspace ?? Fixtures::webspace(), 'en', $path);
        $request->attributes->set('object', $object);

        return $request;
    }

    /**
     * @return array<string, string>
     */
    private function attributes(WidgetRenderer $renderer, ?Request $request = null): array
    {
        $html = (string) $renderer->render($request ?? Fixtures::request(Fixtures::webspace()));
        self::assertStringStartsWith('<script', $html);
        preg_match_all(
            '/\s([a-z0-9-]+)(?:="([^"]*)")?/',
            substr($html, 7, strpos($html, '>') - 7),
            $matches,
            \PREG_SET_ORDER
        );

        $attributes = [];
        foreach ($matches as $match) {
            $attributes[$match[1]] = html_entity_decode($match[2] ?? '', \ENT_QUOTES);
        }

        return $attributes;
    }
}
