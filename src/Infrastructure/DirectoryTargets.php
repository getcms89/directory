<?php

declare(strict_types=1);

namespace Cms89\Directory\Infrastructure;

use Cms89\Cms\Plugins\Contracts\PluginManager;
use Cms89\Cms\Site\Contracts\NavigationTarget;
use Cms89\Cms\Site\Contracts\NavigationTargetProvider;
use Cms89\Cms\Site\Contracts\SitemapEntry;
use Cms89\Cms\Site\Contracts\SitemapProvider;
use Cms89\Directory\Application\Catalogue;
use Cms89\Directory\Domain\Entries;
use Cms89\Directory\Domain\Entry;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AutoconfigureTag('app.navigation_target_provider')]
#[AutoconfigureTag('app.sitemap_provider')]
final readonly class DirectoryTargets implements NavigationTargetProvider, SitemapProvider
{
    public function __construct(
        private Entries $directory,
        private PluginManager $plugins,
        private Catalogue $catalogue,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function type(): string
    {
        return 'directory';
    }

    public function all(): array
    {
        if (!$this->plugins->isEnabled('directory')) {
            return [];
        }

        return [$this->indexTarget(), ...array_map($this->entryTarget(...), $this->directory->forAdministration())];
    }

    public function find(string $id): ?NavigationTarget
    {
        if (!$this->plugins->isEnabled('directory')) {
            return null;
        }
        if ('index' === $id) {
            return $this->indexTarget();
        }

        $entry = $this->directory->findByNavigationId($id);

        return null === $entry ? null : $this->entryTarget($entry);
    }

    public function entries(): iterable
    {
        if (!$this->plugins->isEnabled('directory')) {
            return;
        }
        yield new SitemapEntry($this->urls->generate('directory_index', referenceType: UrlGeneratorInterface::ABSOLUTE_URL));
        foreach ($this->directory->published() as $entry) {
            yield new SitemapEntry(
                $this->urls->generate('directory_entry', ['slug' => $entry->slug()], UrlGeneratorInterface::ABSOLUTE_URL),
                $entry->updatedAt(),
            );
        }
    }

    private function indexTarget(): NavigationTarget
    {
        return new NavigationTarget('directory', 'index', $this->catalogue->heading(),
            $this->urls->generate('directory_index'), $this->urls->generate('admin_directory_index'));
    }

    private function entryTarget(Entry $entry): NavigationTarget
    {
        return new NavigationTarget(
            'directory', $entry->navigationId(), $entry->name(), $entry->published() ? $this->urls->generate('directory_entry', ['slug' => $entry->slug()]) : null,
            $this->urls->generate('admin_directory_edit', ['slug' => $entry->slug()]), $entry->published() ? 'published' : 'draft',
        );
    }
}
