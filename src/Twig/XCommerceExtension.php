<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Twig;

use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class XCommerceExtension extends AbstractExtension
{
    public function __construct(
        private readonly WidgetRenderer $renderer,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('x_commerce_widget', $this->widget(...), ['is_safe' => ['html']]),
        ];
    }

    public function widget(): string
    {
        $request = $this->requestStack->getMainRequest();
        if (null === $request) {
            return '';
        }

        $request->attributes->set(WidgetRenderer::RENDERED_ATTRIBUTE, true);

        return $this->renderer->render($request) ?? '';
    }
}
