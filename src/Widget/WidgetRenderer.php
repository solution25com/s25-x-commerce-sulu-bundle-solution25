<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Widget;

use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Lead\LeadService;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Sulu\Component\Localization\Localization;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\HttpFoundation\Request;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Page\Domain\Model\Page;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class WidgetRenderer
{
    public const RENDERED_ATTRIBUTE = '_x_commerce_rendered';

    public const TOOLS_ROUTE = 'x_commerce_sulu_tools_products';

    public const DEFAULT_CONSENT_COOKIE = 'x-commerce-chat';

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly ShopKeys $shopKeys,
        private readonly string $suluContext,
        private readonly string $widgetFile,
        private readonly ?SettingsStore $settings = null,
        private readonly ?UrlGeneratorInterface $urls = null,
        private readonly ?LeadService $leads = null,
        private readonly ?ContentIndex $content = null,
        private readonly ?AccessControlManagerInterface $accessControl = null,
    ) {
    }

    public function isActive(?string $webspaceKey): bool
    {
        return $this->isEnabled($webspaceKey) && null !== $this->shopKeys->keyFor((string) $webspaceKey);
    }

    public function isEnabled(?string $webspaceKey): bool
    {
        return null !== $webspaceKey && (bool) $this->resolve($webspaceKey)['enabled'];
    }

    /**
     * @return array{required: bool, cookie: string, source: string}
     */
    public function consent(?string $webspaceKey): array
    {
        $override = null !== $webspaceKey ? ($this->config['webspaces'][$webspaceKey]['consent'] ?? []) : [];
        $required = (bool) ($override['required'] ?? $this->config['consent']['required'] ?? false);
        $cookie = $override['cookie'] ?? $this->config['consent']['cookie'] ?? null;
        $source = \array_key_exists('required', $override) ? 'webspace' : 'config';

        $saved = null !== $webspaceKey ? $this->settings?->consentRequired($webspaceKey) : null;
        if (null !== $saved) {
            $required = $saved;
            $source = 'admin';
        }
        $cookie = (null !== $webspaceKey ? $this->settings?->consentCookie($webspaceKey) : null) ?? $cookie;
        $cookie = \is_string($cookie) && '' !== trim($cookie) ? trim($cookie) : self::DEFAULT_CONSENT_COOKIE;

        return ['required' => $required, 'cookie' => $cookie, 'source' => $source];
    }


    public function toolsUrl(Request $request): ?string
    {
        if (null === $this->urls) {
            return null;
        }

        try {
            $products = $this->urls->generate(self::TOOLS_ROUTE);
        } catch (\Throwable) {
            return null;
        }

        $base = preg_replace('#/products$#', '', (string) parse_url($products, \PHP_URL_PATH));

        return \is_string($base) && '' !== $base ? $base : null;
    }

    /**
     * @return list<string>
     */
    public function toolFeatures(?string $webspaceKey): array
    {
        if (
            null === $webspaceKey
            || \in_array('contact_form_submit', (array) ($this->config['tools']['disabled'] ?? []), true)
        ) {
            return [];
        }

        return null !== $this->leads && $this->leads->isAvailable($webspaceKey) ? ['contact'] : [];
    }

    public function supports(Request $request): bool
    {
        if ('website' !== $this->suluContext) {
            return false;
        }

        if ($request->attributes->get('preview') || $request->attributes->get('partial')) {
            return false;
        }

        return $this->isActive($this->webspaceKey($request));
    }

    public function autoInject(Request $request): bool
    {
        return (bool) $this->resolve($this->webspaceKey($request))['auto_inject'];
    }

    public function render(Request $request): ?string
    {
        if (!$this->supports($request)) {
            return null;
        }

        $webspace = $this->webspace($request);
        $config = $this->resolve($webspace?->getKey());
        $assets = $request->getBasePath() . '/bundles/xcommercesulu/';
        $src = $config['widget_url'] ?? $assets . 'widget.js?v=' . (@filemtime($this->widgetFile) ?: '0');

        $attributes = [
            'data-solu1-x-commerce' => '',
            'data-api' => $this->shopKeys->apiUrl(),
            'data-shop-key' => null !== $webspace ? $this->shopKeys->keyFor($webspace->getKey()) : null,
            'data-locale' => $this->locale($request),
            'data-webspace' => $webspace?->getKey(),
            'data-site-name' => $webspace?->getName(),
            'data-name' => $config['assistant_name'],
            'data-search' => $config['search']['enabled'] ? ($config['search']['selector'] ?: 'auto') : 'off',
            'data-assets' => $assets,
        ];

        $consent = $this->consent($webspace?->getKey());
        if ($consent['required']) {
            $attributes['data-consent-cookie'] = $consent['cookie'];
        }

        $tools = $this->toolsUrl($request);
        $features = $this->toolFeatures($webspace?->getKey());
        if (null !== $tools && [] !== $features) {
            $attributes['data-tools'] = $tools;
            $attributes['data-tool-features'] = implode(',', $features);
        }

        // Only on public Sulu content may the widget send the page path (never the query or fragment); elsewhere it
        // sends only the site address.
        if ($this->isPublicPage($request, $webspace)) {
            $attributes['data-public-page'] = '1';
        }

        if ($config['consent']['cmp_vendor']) {
            $attributes = [
                'type' => 'text/plain',
                'class' => 'cmplazyload',
                'data-cmp-vendor' => $config['consent']['cmp_vendor'],
                'data-cmp-src' => $src,
            ] + $attributes;
        } else {
            $attributes = ['src' => $src] + $attributes;
        }

        $html = '<script';
        foreach ($attributes as $name => $value) {
            if (null === $value) {
                continue;
            }
            $html .= '' === $value
                ? ' ' . $name
                : \sprintf(' %s="%s"', $name, htmlspecialchars((string) $value, \ENT_QUOTES));
        }

        return $html . ' async></script>';
    }

    /**
     * @return array<string, mixed>
     */
    private function resolve(?string $webspaceKey): array
    {
        $config = $this->config;
        $override = null !== $webspaceKey ? ($config['webspaces'][$webspaceKey] ?? []) : [];

        foreach (['enabled', 'auto_inject', 'assistant_name'] as $key) {
            if (\array_key_exists($key, $override)) {
                $config[$key] = $override[$key];
            }
        }

        $saved = null !== $webspaceKey ? $this->settings?->widgetEnabled($webspaceKey) : null;
        if (null !== $saved) {
            $config['enabled'] = $saved;
        }

        $config['search'] = array_replace($config['search'], $override['search'] ?? []);
        $config['enabled'] = $this->config['enabled'] && $config['enabled'];

        return $config;
    }


    public function webspaceKey(Request $request): ?string
    {
        return $this->webspace($request)?->getKey();
    }

    /**
     * A published Sulu page or article that every visitor may see and that is not under an excluded path. Other
     * pages (custom controllers, token links, access-restricted pages) are not public.
     */
    private function isPublicPage(Request $request, ?Webspace $webspace): bool
    {
        $object = $request->attributes->get('object');
        if (
            null === $webspace
            || !$object instanceof DimensionContentInterface
            || DimensionContentInterface::STAGE_LIVE !== $object->getStage()
        ) {
            return false;
        }

        $attributes = $request->attributes->get('_sulu');
        $path = $attributes instanceof RequestAttributes ? $attributes->getAttribute('resourceLocator') : null;
        $path = \is_string($path) && '' !== $path ? $path : $request->getPathInfo();
        if (true === $this->content?->isExcludedAddress($webspace->getKey(), $path, $object->getLocale())) {
            return false;
        }

        if (!$webspace->hasWebsiteSecurity()) {
            return true;
        }

        // With website security, only pages without their own permissions are open to everyone.
        $resource = $object->getResource();
        if (null === $this->accessControl || !$resource instanceof Page) {
            return false;
        }
        try {
            return [] === ($this->accessControl->getPermissions(Page::class, $resource->getUuid()) ?? []);
        } catch (\Throwable) {
            return false;
        }
    }

    private function webspace(Request $request): ?Webspace
    {
        $attributes = $request->attributes->get('_sulu');
        $webspace = $attributes instanceof RequestAttributes ? $attributes->getAttribute('webspace') : null;

        return $webspace instanceof Webspace ? $webspace : null;
    }

    private function locale(Request $request): string
    {
        $attributes = $request->attributes->get('_sulu');
        $localization = $attributes instanceof RequestAttributes ? $attributes->getAttribute('localization') : null;

        return $localization instanceof Localization ? $localization->getLocale() : $request->getLocale();
    }
}
