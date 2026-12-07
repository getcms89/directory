<?php

declare(strict_types=1);

namespace Cms89\Directory\Infrastructure;

use Cms89\Cms\Backups\Contracts\RetainedMediaAssets;
use Cms89\Cms\Media\Contracts\MediaUsageProvider;
use Cms89\Cms\Media\Contracts\MediaUse;
use Cms89\Cms\Plugins\Contracts\PluginManager;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.media_usage_provider')]
#[AutoconfigureTag('app.backup_retained_media')]
final readonly class PhotoUsage implements MediaUsageProvider, RetainedMediaAssets
{
    public function __construct(private Connection $connection, private PluginManager $plugins)
    {
    }

    public function assetIds(): iterable
    {
        yield from $this->connection->iterateColumn('SELECT DISTINCT asset_id FROM plugin_directory_photos');
    }

    public function all(): array
    {
        return $this->uses($this->query());
    }

    public function forAssets(array $assetIds): array
    {
        return [] === $assetIds ? [] : $this->uses($this->query()->andWhere('p.asset_id IN (:assets)')
            ->setParameter('assets', $assetIds, ArrayParameterType::STRING));
    }

    public function forContent(string $type, string $id): array
    {
        return 'directory' !== $type ? [] : $this->uses($this->query()->andWhere('e.navigation_id = :entry')->setParameter('entry', $id));
    }

    public function isPublished(string $assetId): bool
    {
        return $this->plugins->isEnabled('directory') && false !== $this->query()->select('1')
            ->andWhere('p.asset_id = :asset')->andWhere('e.published = true')
            ->setParameter('asset', $assetId)->setMaxResults(1)->executeQuery()->fetchOne();
    }

    private function query(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('p.asset_id', 'e.navigation_id', 'e.name', 'e.published')
            ->from('plugin_directory_photos', 'p')->innerJoin('p', 'plugin_directory_entries', 'e', 'e.slug = p.entry_slug');
    }

    /** @return list<MediaUse> */
    private function uses(QueryBuilder $query): array
    {
        $enabled = $this->plugins->isEnabled('directory');

        return array_map(static fn (array $row): MediaUse => new MediaUse(
            $row['asset_id'], 'directory', $row['navigation_id'], $row['name'], true, $enabled && (bool) $row['published'],
        ), $query->executeQuery()->fetchAllAssociative());
    }
}
