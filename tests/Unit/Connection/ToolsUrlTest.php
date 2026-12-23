<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Connection;

use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\Tests\Unit\Fixtures;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class ToolsUrlTest extends TestCase
{
    public function testKeepsTheInstallationsBasePath(): void
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/app/x-commerce/tools/products');

        self::assertSame('https://shop.example/app/x-commerce/tools', $this->client($urls)->toolsUrl('shop'));
    }

    public function testRootInstallationsAndNoRouterUseTheRootPath(): void
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/x-commerce/tools/products');

        self::assertSame('https://shop.example/x-commerce/tools', $this->client($urls)->toolsUrl('shop'));
        self::assertSame('https://shop.example/x-commerce/tools', $this->client(null)->toolsUrl('shop'));
    }

    private function client(?UrlGeneratorInterface $urls): XCommerceClient
    {
        $manager = $this->createMock(WebspaceManagerInterface::class);
        $manager->method('findUrlByResourceLocator')->willReturn('https://shop.example/app/de');
        $manager->method('findWebspaceByKey')->willReturn(Fixtures::webspace());

        return new XCommerceClient(new ShopKeys(Fixtures::config()), $manager, 'test', null, $urls);
    }
}
