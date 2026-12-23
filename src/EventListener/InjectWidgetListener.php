<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\EventListener;

use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

final class InjectWidgetListener
{
    public function __construct(private readonly WidgetRenderer $renderer)
    {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        if (
            $request->attributes->get(WidgetRenderer::RENDERED_ATTRIBUTE)
            || $response instanceof StreamedResponse
            || $response instanceof BinaryFileResponse
            || $response->getStatusCode() >= 300
            || 'html' !== $request->getRequestFormat()
            || !str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'html')
            || !$this->renderer->autoInject($request)
        ) {
            return;
        }

        $content = $response->getContent();
        if (false === $content || str_contains($content, 'data-solu1-x-commerce')) {
            return;
        }

        $position = strripos($content, '</body>');
        if (false === $position) {
            return;
        }

        $tag = $this->renderer->render($request);
        if (null === $tag) {
            return;
        }

        $response->setContent(substr($content, 0, $position) . $tag . "\n" . substr($content, $position));
    }
}
