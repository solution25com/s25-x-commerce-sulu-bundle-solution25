<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Controller\Admin;

use Solu1\XCommerceSulu\Connection\Capabilities;
use Solu1\XCommerceSulu\Connection\PluginSignature;
use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class SettingsController implements SecuredControllerInterface
{
    public function __construct(
        private readonly SettingsStore $settings,
        private readonly XCommerceClient $client,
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
            return self::error('Unknown webspace.', 404);
        }

        if (!$this->settings->isAvailable()) {
            return self::error(
                'The settings table does not exist yet. '
                . 'Run bin/console doctrine:migrations:migrate (or doctrine:schema:update) once.',
                503
            );
        }

        $body = json_decode($request->getContent() ?: '{}', true);
        if (!\is_array($body)) {
            return self::error('Invalid request.', 400);
        }

        if (!$this->settings->encryptionUsable()) {
            return self::error(
                'The encryption key (XC_ENCRYPTION_KEY) is not a valid key: 32 bytes, as base64 or 64 hex characters. '
                . 'Nothing was saved.',
                422,
            );
        }

        $widgetEnabled = $body['widgetEnabled'] ?? true;
        if (!\is_bool($widgetEnabled)) {
            return self::error('widgetEnabled must be true or false.', 422);
        }

        $shopKey = \is_string($body['shopKey'] ?? null) && '' !== trim($body['shopKey'])
            ? trim($body['shopKey'])
            : null;
        if (null !== $shopKey) {
            if (!preg_match('/^[A-Za-z0-9_-]{8,200}$/', $shopKey)) {
                return self::error('This is not a shop key. Copy it again from X-Commerce.', 422);
            }
            $other = $this->settings->webspaceUsingKey($shopKey, $webspaceKey);
            if (null !== $other) {
                $name = $this->webspaceManager->findWebspaceByKey($other)?->getName() ?? $other;

                return self::error(
                    'Not saved: webspace "' . $name . '" already uses this shop key. '
                    . 'Each webspace needs its own shop in X-Commerce.',
                    409,
                );
            }

            $check = $this->client->heartbeat($webspaceKey, null, $shopKey);
            if (!$check->isConnected()) {
                return self::error(
                    'Not saved: ' . $check->message,
                    422,
                    ['check' => array_diff_key($check->toArray(), ['url' => true])]
                );
            }
        }

        $pluginSecret = \is_string($body['pluginSecret'] ?? null) && '' !== trim($body['pluginSecret'])
            ? trim($body['pluginSecret'])
            : null;
        if (null !== $pluginSecret && !PluginSignature::isSecret($pluginSecret)) {
            return self::error('This is not a signing secret. Copy it again from X-Commerce.', 422);
        }
        if (null !== $pluginSecret && !$this->settings->supportsPluginSecret()) {
            return self::error('Run bin/console doctrine:migrations:migrate once to save the signing secret.', 503);
        }
        $pairing = null;
        $forgetSecret = false;
        $secret = $pluginSecret ?? $this->settings->pluginSecret($webspaceKey);
        if (null !== $secret) {
            $pairing = $this->client->connect($webspaceKey, $secret, $shopKey);
            if (null !== $pluginSecret && 'rejected' === $pairing['status']) {
                return self::error('Not saved: ' . $pairing['message'], 422);
            }
            // A new shop key with the old signing secret: X-Commerce issued a new secret with the new key.
            $forgetSecret = null !== $shopKey && 'rejected' === $pairing['status'];
        }

        $consentRequired = \is_bool($body['consentRequired'] ?? null) ? $body['consentRequired'] : null;
        $consentCookie = \is_string($body['consentCookie'] ?? null) ? trim($body['consentCookie']) : null;
        if (
            null !== $consentCookie
            && '' !== $consentCookie
            && !preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $consentCookie)
        ) {
            return self::error('The cookie name may only contain letters, digits, "-", "_" and ".".', 422);
        }

        $before = $this->settings->fingerprint($webspaceKey);
        $this->settings->save(
            $webspaceKey,
            $shopKey,
            $widgetEnabled,
            self::paths($body['excludePaths'] ?? []),
            $this->tokenStorage?->getToken()?->getUserIdentifier(),
            $consentRequired,
            $consentCookie,
            $pluginSecret,
        );
        if ($forgetSecret) {
            $this->settings->forgetPluginSecret($webspaceKey);
            $pairing = [
                'status' => 'not_configured',
                'message' => 'The saved signing secret belongs to the old shop key. '
                    . 'Paste the signing secret of the new key.',
            ];
        }
        $consentSaved = (null === $consentRequired && null === $consentCookie) || $this->settings->supportsConsent();
        $changed = $this->settings->fingerprint($webspaceKey) !== $before;

        // Cached pages show the widget settings, so they are cleared only when something changed.
        $cacheCleared = false;
        if ($changed) {
            $this->capabilities?->forget($webspaceKey);
            try {
                if (null !== $this->cacheManager && $this->cacheManager->supportsClear()) {
                    $this->cacheManager->clear();
                    $cacheCleared = true;
                }
            } catch (\Throwable) {
            }
        }

        $response = new JsonResponse(
            [
                'saved' => true,
                'changed' => $changed,
                'shopKeyChanged' => null !== $shopKey,
                'cacheCleared' => $cacheCleared,
                'consentSaved' => $consentSaved,
                'pairing' => $pairing,
            ]
            + ($consentSaved ? [] : [
                'message' => 'Saved, except the cookie consent settings: '
                    . 'run bin/console doctrine:migrations:migrate once.',
            ])
        );
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * @return list<string>
     */
    private static function paths(mixed $value): array
    {
        $items = \is_array($value) ? $value : explode(',', (string) $value);
        $paths = [];
        foreach ($items as $item) {
            if (!\is_string($item)) {
                continue;
            }
            $path = trim(preg_replace('#[*\s]+$#', '', trim($item)) ?? '', '/');
            if ('' !== $path) {
                $paths[] = '/' . $path;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * @param array<string, mixed> $extra
     */
    private static function error(string $message, int $status, array $extra = []): JsonResponse
    {
        return new JsonResponse(['saved' => false, 'message' => $message] + $extra, $status);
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
