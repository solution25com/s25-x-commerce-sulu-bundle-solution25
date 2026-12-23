<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Shop;

use Solu1\XCommerceSulu\Content\ContentIndex;

final class ShopInfo
{
    public const MAX_PAGES = 6;
    public const PAGE_TEXT_LENGTH = 1200;

    private const INFO_PAGE = '/shipping|delivery|versand|liefer|return|retour|widerruf|payment|zahlung|faq|questions'
        . '|fragen|about|ueber-uns|über uns|contact|kontakt|imprint|impressum|terms|agb|conditions/iu';

    private const INDEX_WINDOW = 200;

    private const FACT_FIELDS = [
        'email' => ['contact_email', 'email'],
        'phone' => ['phone', 'telephone'],
        'address' => ['address'],
        'openingHours' => ['opening_hours', 'openingHours'],
    ];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly ContentIndex $content,
        private readonly ProductCatalog $products,
        private readonly ProductPageRepository $pages,
        private readonly array $config = [],
    ) {
    }

    /**
     * @param array<string, mixed> $siteInfo
     * @return array<string, mixed>
     */
    public function build(array $siteInfo, string $webspaceKey, string $locale): array
    {
        $facts = (array) ($siteInfo['facts'] ?? []);

        $info = ['shopName' => $siteInfo['name'] ?? null];
        foreach (self::FACT_FIELDS as $field => $keys) {
            foreach ($keys as $key) {
                if (\is_scalar($facts[$key] ?? null) && '' !== (string) $facts[$key]) {
                    $info[$field] = (string) $facts[$key];
                    break;
                }
            }
        }

        $productCount = $this->products->count($webspaceKey, $locale);

        $info += [
            'url' => $siteInfo['url'] ?? null,
            'currency' => $productCount > 0 ? $this->products->currency() : null,
            'locale' => $locale,
            'languages' => $siteInfo['locales'] ?? null,
            'facts' => [] !== $facts ? $facts : null,
            'contactRequests' => $siteInfo['contactRequests'] ?? null,
            'products' => $productCount,
            'pages' => $this->pages($webspaceKey, $locale),
            'platform' => 'sulu',
        ];

        return array_filter($info, static fn (mixed $value): bool => null !== $value && [] !== $value && '' !== $value);
    }

    /**
     * @return list<array{title: string, url: ?string, text: string}>
     */
    public function pages(string $webspaceKey, string $locale): array
    {
        if (!$this->content->isAvailable()) {
            return [];
        }

        $paths = array_values(array_filter(array_map(
            static fn (mixed $path): string => \is_string($path) ? '/' . trim($path, " /") : '',
            (array) ($this->config['shop_info']['pages'] ?? []),
        ), static fn (string $path): bool => '' !== $path));
        $auto = [] === $paths && (bool) ($this->config['shop_info']['auto_pages'] ?? true);
        if ([] === $paths && !$auto) {
            return [];
        }

        try {
            $documents = $this->content->documents($webspaceKey, $locale, null, self::INDEX_WINDOW);
        } catch (\Throwable $e) {
            return [];
        }

        $pages = [];
        foreach ($documents as $document) {
            $path = $document['path'] ?? '';
            $match = $auto
                ? '/' !== $path
                    && (preg_match(self::INFO_PAGE, (string) $path) || preg_match(self::INFO_PAGE, $document['title']))
                : \in_array('/' . trim((string) $path, '/'), $paths, true);
            if (!$match) {
                continue;
            }
            $pages[$document['id']] = [
                'title' => $document['title'],
                'url' => $document['url'],
                'text' => $document['text'],
                'path' => (string) $path,
                'type' => $document['type'],
            ];
        }

        $pageIds = array_keys(array_filter($pages, static fn (array $page): bool => 'pages' === $page['type']));
        $live = $this->pages->livePages($webspaceKey, $locale, null, $pageIds);
        foreach ($pages as $id => $page) {
            $text = isset($live[$id]) ? ProductPageRepository::text($live[$id]['data'], $page['title']) : [];
            $text = \count($text) >= \count($page['text']) ? $text : $page['text'];
            $pages[$id]['text'] = ProductMapper::plain(implode(' ', $text), self::PAGE_TEXT_LENGTH) ?? '';
            if ('' === $pages[$id]['text']) {
                unset($pages[$id]);
            }
        }

        if ($auto) {
            uasort(
                $pages,
                static fn (array $a, array $b): int => substr_count($a['path'], '/') <=> substr_count($b['path'], '/')
            );
        } else {
            uasort(
                $pages,
                static fn (array $a, array $b): int => array_search($a['path'], $paths, true)
                    <=> array_search($b['path'], $paths, true)
            );
        }

        return array_values(array_map(
            static fn (array $page): array => [
                'title' => $page['title'],
                'url' => $page['url'],
                'text' => $page['text'],
            ],
            \array_slice($pages, 0, self::MAX_PAGES),
        ));
    }
}
