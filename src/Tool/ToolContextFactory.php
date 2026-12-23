<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tool;

use Sulu\Component\Localization\Localization;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\HttpFoundation\Request;

final class ToolContextFactory
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly array $config,
        private readonly ?\Solu1\XCommerceSulu\Settings\SettingsStore $settings = null,
    ) {
    }

    public function create(
        ?string $webspaceKey,
        ?string $locale,
        ?Request $request = null,
        string $caller = 'api'
    ): ToolContext {
        $webspace = $this->webspace($webspaceKey, $request);

        $locales = array_map(
            static fn (Localization $localization): string => $localization->getLocale(),
            $webspace->getAllLocalizations()
        );
        $default = $webspace->getDefaultLocalization()?->getLocale() ?? ($locales[0] ?? 'en');
        $locales = array_values(array_unique([$default, ...$locales]));

        $locale = $locale ?: $this->requestLocale($request, $webspace) ?: $default;
        if (!\in_array($locale, $locales, true)) {
            throw new ToolException(ToolException::UNKNOWN_SITE, \sprintf(
                'The site "%s" has no language "%s". Available: %s.',
                $webspace->getKey(),
                $locale,
                implode(', ', $locales)
            ));
        }

        return new ToolContext($webspace->getKey(), $webspace->getName(), $locale, $locales, $caller);
    }

    /**
     * @return list<Webspace>
     */
    public function enabledWebspaces(): array
    {
        $webspaces = [];
        foreach ($this->webspaceManager->getWebspaceCollection() as $webspace) {
            $enabled = $this->settings?->widgetEnabled($webspace->getKey())
                ?? ($this->config['webspaces'][$webspace->getKey()]['enabled'] ?? $this->config['enabled']);
            if ($enabled) {
                $webspaces[] = $webspace;
            }
        }

        return $webspaces;
    }

    private function webspace(?string $key, ?Request $request): Webspace
    {
        $enabled = $this->enabledWebspaces();
        $keys = array_map(static fn (Webspace $webspace): string => $webspace->getKey(), $enabled);

        $key = $key ?: $this->requestWebspace($request)?->getKey();

        if (null === $key) {
            if (1 !== \count($enabled)) {
                throw new ToolException(
                    ToolException::UNKNOWN_SITE,
                    \sprintf('Say which site: %s.', implode(', ', $keys) ?: 'none is enabled')
                );
            }

            return $enabled[0];
        }

        foreach ($enabled as $webspace) {
            if ($webspace->getKey() === $key) {
                return $webspace;
            }
        }

        throw new ToolException(ToolException::UNKNOWN_SITE, \sprintf(
            'The assistant is not enabled for the site "%s". Available: %s.',
            $key,
            implode(', ', $keys) ?: 'none'
        ));
    }

    private function requestWebspace(?Request $request): ?Webspace
    {
        $attributes = $request?->attributes->get('_sulu');

        return \is_object($attributes) && method_exists($attributes, 'getAttribute')
            ? $attributes->getAttribute('webspace')
            : null;
    }

    private function requestLocale(?Request $request, Webspace $webspace): ?string
    {
        $attributes = $request?->attributes->get('_sulu');
        if (
            !\is_object($attributes)
            || !method_exists($attributes, 'getAttribute')
            || $attributes->getAttribute('webspace')?->getKey() !== $webspace->getKey()
        ) {
            return null;
        }

        $localization = $attributes->getAttribute('localization');

        return $localization instanceof Localization ? $localization->getLocale() : null;
    }
}
