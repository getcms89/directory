<?php

declare(strict_types=1);

namespace Cms89\Directory\Application;

use Cms89\Cms\Plugins\Contracts\PluginManager;
use Cms89\Directory\Domain\Entries;
use Cms89\Directory\Domain\Entry;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class Catalogue
{
    public function __construct(
        private Entries $entries,
        private PluginManager $plugins,
        private TranslatorInterface $translator,
    ) {
    }

    public function locale(): string
    {
        return $this->plugins->settings('directory')['language'];
    }

    public function heading(): string
    {
        return $this->plugins->settings('directory')['heading'] ?: $this->translator->trans('Directory', domain: 'directory', locale: $this->locale());
    }

    /** @return array<string, mixed> Template variables for the catalogue. */
    public function renderData(
        DirectoryQuery $query,
        string $action,
        bool $showMap = true,
        string $categoryId = '',
    ): array {
        $entries = $this->entries->published($categoryId);
        $categories = array_values(array_unique(array_map(static fn (Entry $entry): string => $entry->category(), $entries)));
        if (class_exists(\Collator::class)) {
            $collator = new \Collator($this->locale());
            usort($entries, static fn (Entry $a, Entry $b): int => $collator->compare($a->name(), $b->name()));
            $collator->sort($categories, \Collator::SORT_STRING);
        } else {
            natcasesort($categories);
        }
        $words = preg_split('/\s+/u', self::searchText($query->directory_q), flags: \PREG_SPLIT_NO_EMPTY) ?: [];
        $category = '' === $categoryId ? trim($query->directory_category) : '';
        $matching = [];
        $hasMap = false;
        foreach ($entries as $entry) {
            $hasMap = $hasMap || null !== $entry->latitude();
            $text = self::searchText(implode(' ', [$entry->name(), $entry->category(), $entry->address(), $entry->description()]));
            if (('' === $category || $category === $entry->category()) && array_all($words, static fn (string $word): bool => str_contains($text, $word))) {
                $matching[$entry->slug()] = true;
            }
        }

        return [
            'entries' => $entries, 'categories' => $categories, 'matching' => $matching,
            'search' => trim($query->directory_q), 'category' => $category, 'directoryAction' => $action,
            'showMap' => $showMap && $hasMap, 'fixedCategory' => '' !== $categoryId, 'language' => $this->locale(),
        ];
    }

    public static function searchText(string $text): string
    {
        $text = mb_strtolower($text);
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_D) ?: $text;
        }

        return trim(str_replace('œ', 'oe', preg_replace('/\p{M}/u', '', $text) ?? $text));
    }
}
