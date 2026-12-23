<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Controller\Admin;

use Solu1\XCommerceSulu\Connection\Capabilities;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Removes the shop key and signing secret of one webspace, so the assistant disappears there.
 */
final class DisconnectController implements SecuredControllerInterface
{
    public function __construct(
        private readonly SettingsStore $settings,
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly ?TokenStorageInterface $tokenStorage = null,
        private readonly ?CacheManagerInterface $cacheManager = null,
        private readonly ?Capabilities $capabilities = null,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $webspaceKey = (string) $request->query->get('webspace', '');
        if (null === $this->webspaceManager->findWebspaceByKey($webspaceKey)) {
            return new JsonResponse(['message' => 'Unknown webspace.'], 404);
        }

        $this->capabilities?->forget($webspaceKey);
        if (!$this->settings->disconnect($webspaceKey, $this->tokenStorage?->getToken()?->getUserIdentifier())) {
            return new JsonResponse(
                ['message' => 'Run bin/console doctrine:migrations:migrate once, then disconnect again.'],
                503,
            );
        }
        try {
            if (null !== $this->cacheManager && $this->cacheManager->supportsClear()) {
                $this->cacheManager->clear();
            }
        } catch (\Throwable) {
        }

        return new JsonResponse(null, 204);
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
