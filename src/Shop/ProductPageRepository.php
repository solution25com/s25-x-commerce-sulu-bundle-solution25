<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Shop;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class ProductPageRepository
{
    private const DIMENSION_CONTENT = 'Sulu\Page\Domain\Model\PageDimensionContentInterface';

    public function __construct(
        private readonly ?EntityManagerInterface $entityManager,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function isAvailable(): bool
    {
        return null !== $this->entityManager && interface_exists(self::DIMENSION_CONTENT);
    }

    /**
     * @param list<string>|null $templates
     * @param list<string>|null $ids
     * @return array<string, array{
     * id: string,
     * title: string,
     * template: string,
     * data: array<string, mixed>
     * }>
     */
    public function livePages(string $webspaceKey, string $locale, ?array $templates, ?array $ids = null): array
    {
        if ([] === $templates || [] === $ids || !$this->isAvailable()) {
            return [];
        }

        try {
            $builder = $this->entityManager->createQueryBuilder()
                ->select('p.uuid AS id', 'dc.title AS title', 'dc.templateKey AS template', 'dc.templateData AS data')
                ->from(self::DIMENSION_CONTENT, 'dc')
                ->join('dc.page', 'p')
                ->where('dc.stage = :stage')
                ->andWhere('dc.locale = :locale')
                ->andWhere('dc.version = 0')
                ->andWhere('p.webspaceKey = :webspace')
                ->orderBy('p.lft', 'ASC')
                ->setParameter('stage', 'live')
                ->setParameter('locale', $locale)
                ->setParameter('webspace', $webspaceKey);

            if (null !== $templates) {
                $builder->andWhere('dc.templateKey IN (:templates)')->setParameter('templates', $templates);
            }

            if (null !== $ids) {
                $builder->andWhere('p.uuid IN (:ids)')->setParameter('ids', $ids);
            }

            $pages = [];
            foreach ($builder->getQuery()->getArrayResult() as $row) {
                $data = $row['data'];
                if (\is_string($data)) {
                    $data = json_decode($data, true);
                }

                $pages[(string) $row['id']] = [
                    'id' => (string) $row['id'],
                    'title' => (string) ($row['title'] ?? ''),
                    'template' => (string) ($row['template'] ?? ''),
                    'data' => \is_array($data) ? $data : [],
                ];
            }

            try {
                foreach ($this->unlocalizedData(array_keys($pages)) as $id => $shared) {
                    $pages[$id]['data'] = array_replace($shared, $pages[$id]['data']);
                }
            } catch (\Throwable $e) {
                $this->logger?->warning(
                    'X-Commerce: unlocalized page data could not be read ({message}).',
                    ['message' => $e->getMessage()]
                );
            }

            return $pages;
        } catch (\Throwable $e) {
            $this->logger?->warning(
                'X-Commerce: product pages could not be read ({message}).',
                ['message' => $e->getMessage()]
            );

            return [];
        }
    }

    /**
     * @param list<string> $ids
     * @return array<string, array<string, mixed>>
     */
    private function unlocalizedData(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.uuid AS id', 'dc.templateData AS data')
            ->from(self::DIMENSION_CONTENT, 'dc')
            ->join('dc.page', 'p')
            ->where('dc.stage = :stage')
            ->andWhere('dc.locale IS NULL')
            ->andWhere('dc.version = 0')
            ->andWhere('p.uuid IN (:ids)')
            ->setParameter('stage', 'live')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getArrayResult();

        $data = [];
        foreach ($rows as $row) {
            $value = \is_string($row['data']) ? json_decode($row['data'], true) : $row['data'];
            if (\is_array($value) && [] !== $value) {
                $data[(string) $row['id']] = $value;
            }
        }

        return $data;
    }

    /**
     * @param list<string>|null $templates
     */
    public function countLivePages(string $webspaceKey, string $locale, ?array $templates = null): ?int
    {
        if (!$this->isAvailable()) {
            return null;
        }
        if ([] === $templates) {
            return 0;
        }

        try {
            $builder = $this->entityManager->createQueryBuilder()
                ->select('COUNT(DISTINCT p.uuid)')
                ->from(self::DIMENSION_CONTENT, 'dc')
                ->join('dc.page', 'p')
                ->where('dc.stage = :stage')
                ->andWhere('dc.locale = :locale')
                ->andWhere('dc.version = 0')
                ->andWhere('p.webspaceKey = :webspace')
                ->setParameter('stage', 'live')
                ->setParameter('locale', $locale)
                ->setParameter('webspace', $webspaceKey);

            if (null !== $templates) {
                $builder->andWhere('dc.templateKey IN (:templates)')->setParameter('templates', $templates);
            }

            return (int) $builder->getQuery()->getSingleScalarResult();
        } catch (\Throwable $e) {
            $this->logger?->warning(
                'X-Commerce: pages could not be counted ({message}).',
                ['message' => $e->getMessage()]
            );

            return null;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public static function text(array $data, string $title = ''): array
    {
        $strings = [];
        array_walk_recursive($data, static function (mixed $value, int|string $key) use (&$strings): void {
            if (
                \is_string($value)
                && !\in_array($key, ['url', 'type', 'template', 'colour', 'color', 'icon', 'id', 'uuid', 'href'], true)
                && !preg_match('#^(https?:|/|\#)[^\s]*$#', trim($value))
            ) {
                $strings[] = $value;
            }
        });

        return \Solu1\XCommerceSulu\Content\ContentIndex::textBlocks($strings, $title);
    }
}
