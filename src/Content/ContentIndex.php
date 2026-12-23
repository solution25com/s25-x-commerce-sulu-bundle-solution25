<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Content;

use CmsIg\Seal\EngineInterface;
use CmsIg\Seal\Exception\DocumentNotFoundException;
use CmsIg\Seal\Search\Condition\Condition;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Twig\Environment;

class ContentIndex
{
    public const INDEX = 'website';

    private const EXCERPT_LENGTH = 160;

    private const EXCLUDE_BUFFER = 3;

    /** @var array<string, string> */
    private array $origins = [];

    public function __construct(
        private readonly ?EngineInterface $engine,
        private readonly ?Environment $twig = null,
        private readonly ?WebspaceManagerInterface $webspaceManager = null,
        private readonly ?string $environment = null,
        /** @var array<string, mixed> */
        private readonly array $config = [],
        private readonly ?SettingsStore $settings = null,
    ) {
    }

    public function isAvailable(): bool
    {
        return null !== $this->engine;
    }

    /**
     * @return array{
     * total: int,
     * results: list<array{id: string, type: string, title: string, url: ?string, excerpt: string}>
     * }
     */
    public function search(string $query, string $webspaceKey, string $locale, int $limit): array
    {
        $excluded = $this->excludedPaths($webspaceKey);

        $result = $this->engine()->createSearchBuilder(self::INDEX)
            ->addFilter(Condition::search($query))
            ->addFilter(Condition::equal('locale', $locale))
            ->addFilter(Condition::equal('webspaces', $webspaceKey))
            ->limit([] === $excluded ? $limit : $limit * self::EXCLUDE_BUFFER)
            ->getResult();

        $results = [];
        $skipped = 0;
        foreach ($result as $document) {
            if ($this->isExcluded($document['url'] ?? null, $excluded)) {
                ++$skipped;
                continue;
            }

            if (\count($results) >= $limit) {
                break;
            }

            $title = (string) ($document['title'] ?? '');
            $results[] = [
                'id' => (string) ($document['resourceId'] ?? ''),
                'type' => (string) ($document['resourceKey'] ?? ''),
                'title' => $title,
                'url' => $this->url($document['url'] ?? null, $webspaceKey, $locale),
                'excerpt' => self::shorten(
                    implode(' ', self::textBlocks($document['content'] ?? [], $title)),
                    self::EXCERPT_LENGTH
                ),
            ];
        }

        return ['total' => max(\count($results), $result->total() - $skipped), 'results' => $results];
    }

    /**
     * @return array{
     * id: string,
     * type: string,
     * title: string,
     * url: ?string,
     * locale: string,
     * text: list<string>,
     * authoredAt: ?string
     * }|null
     */
    public function page(string $webspaceKey, string $locale, ?string $id = null, ?string $address = null): ?array
    {
        $document = null !== $id
            ? $this->documentById($id, $locale)
            : $this->documentByAddress((string) $address, $webspaceKey, $locale);

        if (
            null === $document
            || !\in_array($webspaceKey, (array) ($document['webspaces'] ?? []), true)
            || $this->isExcluded($document['url'] ?? null, $this->excludedPaths($webspaceKey))
        ) {
            return null;
        }

        $title = (string) ($document['title'] ?? '');

        return [
            'id' => (string) ($document['resourceId'] ?? ''),
            'type' => (string) ($document['resourceKey'] ?? ''),
            'title' => $title,
            'url' => $this->url($document['url'] ?? null, $webspaceKey, $locale),
            'locale' => $locale,
            'text' => self::textBlocks($document['content'] ?? [], $title),
            'authoredAt' => \is_string($document['authoredAt'] ?? null) ? $document['authoredAt'] : null,
        ];
    }

    /**
     * @param string|null $resourceKey
     */
    public function count(string $webspaceKey, string $locale, ?string $resourceKey = null): int
    {
        $builder = $this->engine()->createSearchBuilder(self::INDEX)
            ->addFilter(Condition::equal('locale', $locale))
            ->addFilter(Condition::equal('webspaces', $webspaceKey));

        if (null !== $resourceKey) {
            $builder->addFilter(Condition::equal('resourceKey', $resourceKey));
        }

        return $builder->limit(1)->getResult()->total();
    }

    /**
     * @return list<array{
     * id: string,
     * type: string,
     * title: string,
     * path: ?string,
     * url: ?string,
     * text: list<string>,
     * mediaId: ?int
     * }>
     */
    public function documents(
        string $webspaceKey,
        string $locale,
        ?string $query,
        int $limit,
        ?string $resourceKey = null
    ): array {
        $excluded = $this->excludedPaths($webspaceKey);
        $builder = $this->engine()->createSearchBuilder(self::INDEX);

        if (null !== $query && '' !== trim($query)) {
            $builder->addFilter(Condition::search(trim($query)));
        }
        $builder->addFilter(Condition::equal('locale', $locale))
            ->addFilter(Condition::equal('webspaces', $webspaceKey));
        if (null !== $resourceKey) {
            $builder->addFilter(Condition::equal('resourceKey', $resourceKey));
        }

        $documents = [];
        $result = $builder->limit($limit + ([] === $excluded ? 0 : $limit * self::EXCLUDE_BUFFER))->getResult();
        foreach ($result as $document) {
            if ($this->isExcluded($document['url'] ?? null, $excluded)) {
                continue;
            }

            if (\count($documents) >= $limit) {
                break;
            }

            $title = (string) ($document['title'] ?? '');
            $documents[] = [
                'id' => (string) ($document['resourceId'] ?? ''),
                'type' => (string) ($document['resourceKey'] ?? ''),
                'title' => $title,
                'path' => \is_string($document['url'] ?? null) ? $document['url'] : null,
                'url' => $this->url($document['url'] ?? null, $webspaceKey, $locale),
                'text' => self::textBlocks($document['content'] ?? [], $title),
                'mediaId' => is_numeric($document['mediaId'] ?? null) ? (int) $document['mediaId'] : null,
            ];
        }

        return $documents;
    }

    public function absoluteUrl(string $path, string $webspaceKey, string $locale): ?string
    {
        return $this->url($path, $webspaceKey, $locale);
    }

    public function siteOrigin(string $webspaceKey, string $locale): ?string
    {
        return $this->origin($webspaceKey, $locale) ?: null;
    }

    /**
     * @param string|list<mixed> $content
     * @return list<string>
     */
    public static function textBlocks(string|array $content, string $title = ''): array
    {
        $blocks = [];
        $seen = [];

        foreach (\is_array($content) ? $content : [$content] as $block) {
            if (!\is_string($block)) {
                continue;
            }

            $text = trim((string) preg_replace(
                '/\s+/u',
                ' ',
                html_entity_decode(strip_tags($block), \ENT_QUOTES | \ENT_HTML5)
            ));

            if ('' === $text || preg_match('/^[a-z0-9]+(?:[_-][a-z0-9]+)*$/', $text) || isset($seen[$text])) {
                continue;
            }

            if ([] === $blocks && $text === $title) {
                continue;
            }

            $seen[$text] = true;
            $blocks[] = $text;
        }

        return $blocks;
    }

    public static function shorten(string $text, int $length): string
    {
        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
    }

    /**
     * Whether an address on the site falls under the webspace's excluded paths. Accepts a path or a full URL, with or
     * without the locale prefix (e.g. /de/internal/x for the locale de).
     */
    public function isExcludedAddress(string $webspaceKey, string $address, ?string $locale = null): bool
    {
        $excluded = $this->excludedPaths($webspaceKey);
        $path = parse_url($address, \PHP_URL_PATH);
        if ([] === $excluded || !\is_string($path) || '' === $path) {
            return false;
        }

        $path = '/' . trim($path, '/');
        $candidates = [$path];
        if (null !== $locale) {
            $prefixes = array_unique([$locale, strtolower(str_replace('_', '-', $locale)), substr($locale, 0, 2)]);
            foreach ($prefixes as $prefix) {
                if (str_starts_with($path . '/', '/' . $prefix . '/')) {
                    $candidates[] = '/' . ltrim(substr($path, \strlen($prefix) + 1), '/');
                }
            }
        }

        foreach ($candidates as $candidate) {
            if ($this->isExcluded($candidate, $excluded)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function excludedPaths(string $webspaceKey): array
    {
        $paths = $this->settings?->excludePaths($webspaceKey)
            ?? array_merge(
                $this->config['exclude_paths'] ?? [],
                $this->config['webspaces'][$webspaceKey]['exclude_paths'] ?? []
            );

        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $path): string => \is_string($path) ? '/' . trim($path, " /") : '',
            $paths,
        ), static fn (string $path): bool => '/' !== $path && '' !== $path)));
    }

    /**
     * @param list<string> $excluded
     */
    private function isExcluded(mixed $path, array $excluded): bool
    {
        if (!\is_string($path)) {
            return false;
        }

        foreach ($excluded as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    private function engine(): EngineInterface
    {
        return $this->engine ?? throw new \LogicException('The Sulu website search index is not available.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function documentById(string $id, string $locale): ?array
    {
        foreach (['pages', 'articles'] as $resourceKey) {
            try {
                return $this->engine()->getDocument(self::INDEX, $resourceKey . '__' . $id . '__' . $locale);
            } catch (DocumentNotFoundException) {
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function documentByAddress(string $address, string $webspaceKey, string $locale): ?array
    {
        $path = parse_url($address, \PHP_URL_PATH);
        if (!\is_string($path) || '' === $path) {
            return null;
        }

        $path = '/' . trim($path, '/');
        $candidates = [$path];

        $prefixes = array_unique([$locale, strtolower(str_replace('_', '-', $locale)), substr($locale, 0, 2)]);
        foreach ($prefixes as $prefix) {
            if (str_starts_with($path . '/', '/' . $prefix . '/')) {
                $candidates[] = '/' . ltrim(substr($path, \strlen($prefix) + 1), '/');
            }
        }

        foreach (array_unique($candidates) as $candidate) {
            $result = $this->engine()->createSearchBuilder(self::INDEX)
                ->addFilter(Condition::equal('url', $candidate))
                ->addFilter(Condition::equal('locale', $locale))
                ->addFilter(Condition::equal('webspaces', $webspaceKey))
                ->limit(1)
                ->getResult();

            foreach ($result as $document) {
                return $document;
            }
        }

        return null;
    }

    private function url(mixed $path, string $webspaceKey, string $locale): ?string
    {
        if (!\is_string($path) || '' === $path) {
            return null;
        }

        $callable = $this->twig?->getFunction('sulu_content_path')?->getCallable();
        $url = \is_callable($callable) ? (string) $callable($path, $webspaceKey, $locale) : $path;

        $origin = $this->origin($webspaceKey, $locale);
        $parts = parse_url($url);
        if ('' === $origin || !\is_array($parts) || !isset($parts['path'])) {
            return $url;
        }

        return $origin . $parts['path']
            . (isset($parts['query']) ? '?' . $parts['query'] : '')
            . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }

    private function origin(string $webspaceKey, string $locale): string
    {
        $key = $webspaceKey . '|' . $locale;

        if (!isset($this->origins[$key])) {
            $home = $this->webspaceManager?->findUrlByResourceLocator(
                '/',
                $this->environment,
                $locale,
                $webspaceKey
            );
            $parts = \is_string($home) ? parse_url($home) : false;

            $this->origins[$key] = \is_array($parts) && isset($parts['host'])
                ? ($parts['scheme'] ?? 'https') . '://' . $parts['host']
                    . (isset($parts['port']) ? ':' . $parts['port'] : '')
                : '';
        }

        return $this->origins[$key];
    }
}
