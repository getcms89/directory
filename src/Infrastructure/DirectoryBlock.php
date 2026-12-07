<?php

declare(strict_types=1);

namespace Cms89\Directory\Infrastructure;

use Cms89\Cms\Content\Contracts\DynamicBlockType;
use Cms89\Cms\Content\Contracts\EditorBlockProvider;
use Cms89\Cms\Plugins\Contracts\PluginContribution;
use Cms89\Cms\Shared\Error\UserFacingError;
use Cms89\Directory\DirectoryPlugin;
use Cms89\Directory\Domain\Categories;
use Cms89\Directory\Domain\Category;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.document_block_type')]
#[AutoconfigureTag('app.editor_block_provider')]
final readonly class DirectoryBlock implements DynamicBlockType, EditorBlockProvider, PluginContribution
{
    public function __construct(private Categories $categories)
    {
    }

    public function name(): string
    {
        return DirectoryPlugin::ENTRIES_BLOCK;
    }

    public function pluginId(): string
    {
        return 'directory';
    }

    public function maxInstances(): int
    {
        return 1;
    }

    public function normalize(array $settings): array
    {
        $defaults = ['showMap' => true, 'detailLayout' => 'editorial', 'categoryId' => ''];
        $values = $settings + $defaults;
        if ([] !== array_diff_key($settings, $defaults) || !is_bool($values['showMap'])
            || !in_array($values['detailLayout'], ['editorial', 'compact'], true)
            || !is_string($values['categoryId']) || ('' !== $values['categoryId'] && !preg_match('/\A[a-f0-9]{32}\z/', $values['categoryId']))) {
            throw new UserFacingError('Use valid directory block settings.');
        }

        return $values;
    }

    public function blocks(): array
    {
        $categoryOptions = [
            ['value' => '', 'label' => 'All categories'],
            ...array_map(static fn (Category $category): array => ['value' => $category->id(), 'label' => $category->name()], $this->categories->all()),
        ];

        return [[
            'name' => $this->name(), 'plugin' => $this->pluginId(), 'label' => 'Directory', 'glyph' => '⌖',
            'description' => 'Search and filter entries by category, with an optional interactive map.',
            'keywords' => 'directory entries places businesses categories map', 'maxInstances' => $this->maxInstances(), 'defaults' => $this->normalize([]),
            'fields' => [
                ['key' => 'categoryId', 'label' => 'Limit the directory to a category', 'type' => 'select', 'options' => $categoryOptions],
                ['key' => 'showMap', 'label' => 'Show map', 'type' => 'checkbox'],
                ['key' => 'detailLayout', 'label' => 'Entry layout', 'type' => 'select', 'options' => [
                    ['value' => 'editorial', 'label' => 'Editorial with large photo'],
                    ['value' => 'compact', 'label' => 'Compact details'],
                ]],
            ],
        ]];
    }
}
