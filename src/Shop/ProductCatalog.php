<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Shop;

use Psr\Log\LoggerInterface;
use Solu1\XCommerceSulu\Content\ContentIndex;

final class ProductCatalog
{
    public const MAX_PRODUCTS = 6;
    public const DEFAULT_LIMIT = 4;

    private const SEARCH_WINDOW = 50;

    private const LIST_WINDOW = 500;

    private const IMAGE_FORMAT = 'sulu-400x400';

    private readonly ProductMapper $mapper;

    /** @var list<string> */
    private readonly array $templates;

    private readonly string $currency;

    /**
     * @param array<string, mixed> $config
     * @param object|null $mediaManager
     * @param iterable<ProductSourceInterface> $sources
     */
    public function __construct(
        private readonly ContentIndex $content,
        private readonly ProductPageRepository $pages,
        array $config = [],
        private readonly ?object $mediaManager = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly iterable $sources = [],
    ) {
        $products = $config['products'] ?? [];
        $this->templates = array_values(array_filter((array) ($products['templates'] ?? ['product']), 'is_string'));
        $this->currency = (string) ($products['currency'] ?? 'EUR');
        $this->mapper = new ProductMapper($this->currency, (array) ($products['properties'] ?? []));
    }

    public function isConfigured(): bool
    {
        return [] !== $this->templates || [] !== $this->sourceList();
    }

    /**
     * @return list<string>
     */
    public function templates(): array
    {
        return $this->templates;
    }

    /**
     * @return array{query: string, products: list<array<string, mixed>>}
     */
    public function find(string $query, int $limit, string $webspaceKey, string $locale): array
    {
        $query = trim($query);
        $limit = max(1, min(self::MAX_PRODUCTS, $limit));

        foreach ($this->sourceList() as $source) {
            try {
                $products = $source->find($query, $limit, $webspaceKey, $locale);
            } catch (\Throwable $e) {
                $this->logger?->error(
                    'X-Commerce: product source {source} failed ({message}).',
                    ['source' => $source::class, 'message' => $e->getMessage()]
                );

                continue;
            }
            if (null !== $products) {
                // Same rule as for pages: nothing under an excluded path reaches X-Commerce.
                $products = array_values(array_filter(
                    $products,
                    fn (mixed $product): bool => \is_array($product) && !$this->content->isExcludedAddress(
                        $webspaceKey,
                        \is_string($product['url'] ?? null) ? $product['url'] : '',
                        $locale,
                    ),
                ));

                return ['query' => $query, 'products' => \array_slice($products, 0, $limit)];
            }
        }

        if (!$this->isConfigured() || !$this->content->isAvailable() || !$this->pages->isAvailable()) {
            return ['query' => $query, 'products' => []];
        }

        $documents = $this->content->documents(
            $webspaceKey,
            $locale,
            '' !== $query ? $query : null,
            '' !== $query ? self::SEARCH_WINDOW : self::LIST_WINDOW,
            'pages'
        );
        $byId = [];
        foreach ($documents as $document) {
            if ('' !== $document['id']) {
                $byId[$document['id']] ??= $document;
            }
        }
        if ([] === $byId) {
            return ['query' => $query, 'products' => []];
        }

        $pages = $this->pages->livePages($webspaceKey, $locale, $this->templates, array_keys($byId));

        $ids = '' !== $query
            ? array_values(array_filter(array_keys($byId), static fn (string $id): bool => isset($pages[$id])))
            : array_keys($pages);

        $products = [];
        foreach (\array_slice($ids, 0, $limit) as $id) {
            $page = $pages[$id];
            $document = $byId[$id];
            $products[] = $this->mapper->map(
                $id,
                '' !== $page['title'] ? $page['title'] : $document['title'],
                $page['data'],
                $document['url'],
                $this->imageUrl($this->mapper->imageId($page['data']) ?? $document['mediaId'], $webspaceKey, $locale),
            );
        }

        return ['query' => $query, 'products' => $products];
    }

    public function count(string $webspaceKey, string $locale): ?int
    {
        foreach ($this->sourceList() as $source) {
            try {
                $count = $source->count($webspaceKey, $locale);
            } catch (\Throwable) {
                continue;
            }
            if (null !== $count) {
                return $count;
            }
        }

        return $this->isConfigured() ? $this->pages->countLivePages($webspaceKey, $locale, $this->templates) : 0;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    /**
     * @return list<ProductSourceInterface>
     */
    private function sourceList(): array
    {
        return array_values(array_filter(
            \is_array($this->sources) ? $this->sources : iterator_to_array($this->sources, false),
            static fn (mixed $source): bool => $source instanceof ProductSourceInterface,
        ));
    }

    private function imageUrl(?int $mediaId, string $webspaceKey, string $locale): ?string
    {
        if (null === $mediaId || null === $this->mediaManager || !method_exists($this->mediaManager, 'getById')) {
            return null;
        }

        try {
            $media = $this->mediaManager->getById($mediaId, $locale);
            $formats = method_exists($media, 'getFormats') ? (array) $media->getFormats() : [];
            $url = $formats[self::IMAGE_FORMAT] ?? (method_exists($media, 'getUrl') ? $media->getUrl() : null);
        } catch (\Throwable $e) {
            $this->logger?->notice(
                'X-Commerce: product image {id} not found ({message}).',
                ['id' => $mediaId, 'message' => $e->getMessage()]
            );

            return null;
        }

        if (!\is_string($url) || '' === $url) {
            return null;
        }

        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            $origin = $this->content->siteOrigin($webspaceKey, $locale);
            $url = null !== $origin ? $origin . $url : $url;
        }

        return $url;
    }
}
