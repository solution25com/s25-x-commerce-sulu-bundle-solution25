<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tool\Tools;

use Composer\InstalledVersions;
use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Lead\LeadService;
use Solu1\XCommerceSulu\Tool\ToolContext;
use Solu1\XCommerceSulu\Tool\ToolInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;

final class SiteInfoTool implements ToolInterface
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly ContentIndex $content,
        private readonly LeadService $leads,
        private readonly array $config,
        private readonly string $environment,
    ) {
    }

    public function getName(): string
    {
        return 'site_info';
    }

    public function getTitle(): string
    {
        return 'Site information';
    }

    public function getDescription(): string
    {
        return 'Basic facts about this website: its name, address, languages, the contact details and other facts the '
            . 'site owner published for the assistant, and whether contact requests can be sent. '
            . 'Call it once at the start; '
            . 'the facts are the only source for contact details, opening hours and similar information.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function call(array $arguments, ToolContext $context): array
    {
        $facts = array_merge(
            $this->config['facts'] ?? [],
            $this->config['webspaces'][$context->webspaceKey]['facts'] ?? [],
        );

        return [
            'name' => $context->webspaceName,
            'webspace' => $context->webspaceKey,
            'url' => $this->webspaceManager->findUrlByResourceLocator(
                '/',
                $this->environment,
                $context->locale,
                $context->webspaceKey
            ),
            'locale' => $context->locale,
            'locales' => $context->locales,
            'assistantName' => $this->config['webspaces'][$context->webspaceKey]['assistant_name']
                ?? $this->config['assistant_name'],
            'facts' => (object) array_filter(
                $facts,
                static fn (mixed $value): bool => null !== $value && '' !== $value
            ),
            'pages' => $this->content->isAvailable()
                ? $this->content->count($context->webspaceKey, $context->locale)
                : null,
            'contactRequests' => $this->leads->isAvailable($context->webspaceKey),
            'platform' => [
                'name' => 'sulu',
                'version' => $this->version('sulu/sulu'),
                'bundleVersion' => $this->version('solution25/x-commerce-sulu-bundle'),
            ],
        ];
    }

    private function version(string $package): ?string
    {
        return InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null;
    }
}
