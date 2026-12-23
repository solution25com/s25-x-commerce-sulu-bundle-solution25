<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Shop;

interface ProductSourceInterface
{
    public const TAG = 'x_commerce_sulu.product_source';

    /**
     * Products in the shape of ProductMapper::map(); null when this source does not serve the webspace.
     *
     * Return only products that are published and visible to every visitor: these results are public and go to
     * X-Commerce. Products whose URL is under the webspace's excluded paths are removed afterwards by ProductCatalog.
     *
     * @return list<array<string, mixed>>|null
     */
    public function find(string $query, int $limit, string $webspaceKey, string $locale): ?array;

    public function count(string $webspaceKey, string $locale): ?int;
}
