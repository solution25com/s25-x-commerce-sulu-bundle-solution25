<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Controller\Admin;

use Solu1\XCommerceSulu\Connection\SiteChecks;
use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class ConnectionController implements SecuredControllerInterface
{
    public function __construct(
        private readonly XCommerceClient $client,
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly ?SiteChecks $checks = null,
        private readonly ?SettingsStore $settings = null,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $webspaceKey = (string) $request->query->get('webspace', '');
        if (null === $this->webspaceManager->findWebspaceByKey($webspaceKey)) {
            return new JsonResponse(['message' => 'Unknown webspace.'], 404);
        }

        $body = json_decode($request->getContent() ?: '{}', true);
        $shopKey = \is_array($body) && \is_string($body['shopKey'] ?? null) ? $body['shopKey'] : null;
        if (null !== $shopKey && !preg_match('/^[A-Za-z0-9_-]{8,200}$/', trim($shopKey))) {
            return new JsonResponse([
                'status' => 'rejected',
                'message' => 'This is not a shop key. Copy it again from X-Commerce.',
                'httpStatus' => null,
                'origin' => null,
                'checkedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            ]);
        }

        $pasted = \is_array($body) && \is_string($body['pluginSecret'] ?? null) ? trim($body['pluginSecret']) : '';
        $pluginSecret = '' !== $pasted ? $pasted : null;
        $result = $this->client->heartbeat($webspaceKey, null, $shopKey)->toArray();
        unset($result['url']);
        if ('connected' === $result['status']) {
            $connect = $this->client->connect(
                $webspaceKey,
                $pluginSecret ?? $this->settings?->pluginSecret($webspaceKey),
                $shopKey,
            );
            $result['signed'] = [
                'level' => match ($connect['status']) {
                    'connected' => 'ok',
                    'not_configured' => 'skipped',
                    'rejected', 'invalid_url' => 'bad',
                    default => 'warn',
                },
                'detail' => $connect['message'],
            ];
        }
        $result['checkedAt'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
        if (null !== $this->checks) {
            $result['checks'] = [
                'content' => $this->checks->content($webspaceKey),
                'website' => $this->checks->website($webspaceKey, null !== $shopKey ? trim($shopKey) : null),
            ];
        }

        $response = new JsonResponse($result);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }


    public function getSecurityContext(): string
    {
        return SecurityContext::CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }
}
