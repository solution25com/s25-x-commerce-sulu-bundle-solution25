<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Controller\Admin;

use CmsIg\Seal\EngineInterface;
use CmsIg\Seal\Search\Condition\Condition;
use Composer\InstalledVersions;
use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Solu1\XCommerceSulu\Tool\ToolRegistry;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Doctrine\Persistence\ObjectRepository;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TypedFormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class OverviewController implements SecuredControllerInterface
{
    public const CONTRACT_VERSION = '1.0';

    /**
     * @param array<string, mixed> $config
     * @param ObjectRepository<object>|null $formRepository
     */
    public function __construct(
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly array $config,
        private readonly ShopKeys $shopKeys,
        private readonly XCommerceClient $client,
        private readonly ToolRegistry $tools,
        private readonly SettingsStore $settings,
        private readonly ?EngineInterface $engine = null,
        private readonly ?MetadataProviderInterface $formMetadataProvider = null,
        private readonly ?ObjectRepository $formRepository = null,
        private readonly ?WidgetRenderer $widget = null,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $uiLocale = substr((string) ($request->query->get('locale') ?: 'en'), 0, 2);
        $apiUrl = $this->shopKeys->apiUrl();
        $serverApiUrl = $this->shopKeys->serverApiUrl();

        $response = new JsonResponse([
            'versions' => [
                'bundle' => $this->version('solution25/x-commerce-sulu-bundle'),
                'sulu' => $this->version('sulu/sulu'),
                'contract' => self::CONTRACT_VERSION,
            ],
            'connection' => [
                'apiUrl' => $apiUrl,
                'serverApiUrl' => $serverApiUrl !== $apiUrl ? $serverApiUrl : null,
            ],
            'canSave' => $this->settings->isAvailable(),
            'canSaveConsent' => $this->settings->supportsConsent(),
            'tools' => array_map(static fn (array $tool): string => $tool['name'], $this->tools->describe()),
            'consentTool' => $this->config['consent']['cmp_vendor'] ?? null,
            'webspaces' => $this->webspaces(),
            'templates' => $this->templates($uiLocale),
            'forms' => $this->forms(),
            'widget' => ['consentTool' => null !== ($this->config['consent']['cmp_vendor'] ?? null)],
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public static function mask(?string $key): ?string
    {
        if (null === $key) {
            return null;
        }

        return mb_strlen($key) <= 12
            ? str_repeat('•', mb_strlen($key))
            : mb_substr($key, 0, 7) . '…' . mb_substr($key, -4);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function webspaces(): array
    {
        $webspaces = [];
        foreach ($this->webspaceManager->getWebspaceCollection()->getWebspaces() as $webspace) {
            $key = $webspace->getKey();
            $override = $this->config['webspaces'][$key] ?? [];

            $default = $webspace->getDefaultLocalization()?->getLocale();
            $locales = [];
            foreach ($webspace->getAllLocalizations() as $localization) {
                $locale = $localization->getLocale();
                $locales[] = [
                    'locale' => $locale,
                    'default' => $locale === $default,
                    'pages' => $this->countPages($key, $locale),
                ];
            }

            $search = array_replace($this->config['search'] ?? [], $override['search'] ?? []);
            $facts = array_filter(
                array_merge($this->config['facts'] ?? [], $override['facts'] ?? []),
                static fn (mixed $value): bool => null !== $value && '' !== $value,
            );
            $shopKey = $this->shopKeys->keyFor($key);

            $webspaces[] = [
                'key' => $key,
                'name' => $webspace->getName(),
                'locales' => $locales,
                'shopKey' => self::mask($shopKey),
                'shopKeySource' => $this->shopKeys->sourceFor($key),
                'pluginSecret' => null !== $this->settings->pluginSecret($key),
                'toolsUrl' => $this->client->toolsUrl($key),
                'saved' => $this->settings->saved($key),
                'siteOrigin' => $this->client->siteOrigin($key),
                'widget' => $this->settings->widgetEnabled($key)
                    ?? ((bool) $this->config['enabled'] && (bool) ($override['enabled'] ?? true)),
                'autoInject' => (bool) ($override['auto_inject'] ?? $this->config['auto_inject']),
                'assistantName' => (string) ($override['assistant_name'] ?? $this->config['assistant_name']),
                'excludePaths' => $this->settings->excludePaths($key)
                    ?? array_values(array_unique(array_merge(
                        $this->config['exclude_paths'] ?? [],
                        $override['exclude_paths'] ?? []
                    ))),
                'search' => [
                    'enabled' => (bool) ($search['enabled'] ?? false),
                    'selector' => $search['selector'] ?? null,
                ],
                'consent' => $this->widget?->consent($key) ?? [
                    'required' => false,
                    'cookie' => WidgetRenderer::DEFAULT_CONSENT_COOKIE,
                    'source' => 'config',
                ],
                'facts' => (object) $facts,
                'leads' => [
                    'recipient' => $override['leads']['recipient'] ?? $this->config['leads']['recipient'] ?? null,
                    'sender' => $this->config['leads']['sender'] ?? null,
                ],
            ];
        }

        return $webspaces;
    }

    private function countPages(string $webspaceKey, string $locale): ?int
    {
        if (null === $this->engine) {
            return null;
        }

        try {
            return $this->engine->createSearchBuilder('website')
                ->addFilter(Condition::equal('webspaces', $webspaceKey))
                ->addFilter(Condition::equal('locale', $locale))
                ->limit(1)
                ->getResult()
                ->total();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return list<array{key: string, title: string}>
     */
    private function templates(string $locale): array
    {
        try {
            $metadata = $this->formMetadataProvider?->getMetadata('page', $locale, []);
        } catch (\Throwable) {
            return [];
        }

        if (!$metadata instanceof TypedFormMetadata) {
            return [];
        }

        $templates = [];
        foreach ($metadata->getForms() as $key => $form) {
            $templates[] = ['key' => (string) $key, 'title' => $form->getTitle($locale) ?: (string) $key];
        }
        usort($templates, static fn (array $a, array $b): int => strcasecmp($a['title'], $b['title']));

        return $templates;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function forms(): ?array
    {
        if (null === $this->formRepository) {
            return null;
        }

        $forms = [];
        foreach ($this->formRepository->findBy([], ['id' => 'ASC']) as $form) {
            $translation = $form->getTranslation($form->getDefaultLocale(), false, true);
            $fields = [];
            foreach ($form->getFields() as $field) {
                $fields[] = ['key' => $field->getKey(), 'type' => $field->getType()];
            }

            $forms[] = [
                'id' => $form->getId(),
                'title' => $translation?->getTitle() ?? ('#' . $form->getId()),
                'mapping' => $this->mapping($fields),
            ];
        }

        return $forms;
    }

    /**
     * @param list<array{key: string, type: string}> $fields
     * @return array<string, string|null>
     */
    private function mapping(array $fields): array
    {
        $find = static function (array $types, ?string $keyPattern = null) use ($fields): ?string {
            foreach ($fields as $field) {
                if (
                    \in_array($field['type'], $types, true)
                    && (null === $keyPattern || preg_match($keyPattern, $field['key']))
                ) {
                    return $field['key'];
                }
            }

            return null;
        };

        $firstName = $find(['firstName']);
        $lastName = $find(['lastName']);

        return [
            'name' => $find(['fullName'])
                ?? (null !== $firstName && null !== $lastName
                    ? $firstName . ' + ' . $lastName
                    : ($firstName ?? $lastName ?? $find(['text'], '/name/i'))),
            'email' => $find(['email']),
            'message' => $find(['textarea']) ?? $find(['text'], '/message|nachricht|text/i'),
            'consent' => $find(['checkbox', 'privacy'], '/privacy|datenschutz|consent|gdpr|dsgvo/i'),
        ];
    }

    private function version(string $package): ?string
    {
        try {
            return InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null;
        } catch (\Throwable) {
            return null;
        }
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
