<?php

declare(strict_types=1);

namespace Cms89\Directory\Application;

use Cms89\Cms\Shared\Error\UserFacingError;
use Cms89\Directory\Domain\Categories;
use Cms89\Directory\Domain\Category;
use Cms89\Directory\Domain\DirectoryConflict;
use Cms89\Directory\Domain\Entries;

final readonly class DeleteCategory
{
    public function __construct(
        private UnitOfWork $work,
        private Categories $categories,
        private Entries $entries,
    ) {
    }

    public function __invoke(Category $category, int $version, int $expectedCount, ?Category $replacement): void
    {
        $id = $category->id();
        $newId = $replacement?->id();
        if ($newId === $id) {
            throw new UserFacingError('Choose another category for these entries.');
        }

        $this->work->run(function () use ($category, $id, $version, $expectedCount, $replacement, $newId): void {
            $ids = null === $newId ? [$id] : [$id, $newId];
            sort($ids, \SORT_STRING);
            foreach ($ids as $lockedId) {
                $current = $this->categories->lockVersion($lockedId);
                if (null === $current || ($lockedId === $id && $version !== $current)) {
                    throw new DirectoryConflict('The category or its entries changed.');
                }
            }

            $count = $this->entries->countIn($category);
            if ($count !== $expectedCount) {
                throw new DirectoryConflict('The category or its entries changed.');
            }
            if ($count > 0) {
                if (null === $replacement) {
                    throw new UserFacingError('Choose another category for these entries.');
                }
                if ($count !== $this->entries->reassignCategory($category, $replacement)) {
                    throw new DirectoryConflict('The category or its entries changed.');
                }
            }

            $this->categories->remove($category);
        });
    }
}
