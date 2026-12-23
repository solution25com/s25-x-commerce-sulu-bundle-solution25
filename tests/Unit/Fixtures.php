<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit;

use Solu1\XCommerceSulu\XCommerceSuluBundle;
use Sulu\Component\Localization\Localization;
use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;

final class Fixtures
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function config(array $input = []): array
    {
        $extension = (new XCommerceSuluBundle())->getContainerExtension();
        $container = new ContainerBuilder(new ParameterBag([
            'kernel.environment' => 'test',
            'kernel.debug' => false,
            'kernel.build_dir' => sys_get_temp_dir(),
        ]));

        return (new Processor())->processConfiguration($extension->getConfiguration([], $container), [$input]);
    }

    public static function webspace(
        string $key = 'shop',
        string $name = 'Bean & Brew',
        array $locales = ['en']
    ): Webspace {
        $webspace = new Webspace();
        $webspace->setKey($key);
        $webspace->setName($name);
        foreach ($locales as $i => $locale) {
            $localization = new Localization($locale);
            $localization->setDefault(0 === $i);
            $webspace->addLocalization($localization);
            if (0 === $i) {
                $webspace->setDefaultLocalization($localization);
            }
        }

        return $webspace;
    }

    public static function request(?Webspace $webspace, string $locale = 'en', string $path = '/'): Request
    {
        $request = Request::create('https://shop.example' . $path);
        if (null !== $webspace) {
            $request->attributes->set('_sulu', new RequestAttributes([
                'webspace' => $webspace,
                'localization' => new Localization($locale),
            ]));
        }

        return $request;
    }
}
