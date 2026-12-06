<?php

declare(strict_types=1);

namespace Cms89\Directory\Application;

use App\Shared\Error\UserFacingError;
use Cms89\Directory\Domain\Category;
use Cms89\Directory\Infrastructure\Categories;
use Cms89\Directory\Infrastructure\Entries;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;

final readonly class DeleteCategory
{
    public function __construct(
        private EntityManagerInterface $entities,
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

        $this->entities->getConnection()->transactional(function () use ($category, $id, $version, $expectedCount, $replacement, $newId): void {
            $ids = null === $newId ? [$id] : [$id, $newId];
            sort($ids, \SORT_STRING);
            foreach ($ids as $lockedId) {
                $current = $this->categories->lockVersion($lockedId);
                if (null === $current || ($lockedId === $id && $version !== $current)) {
                    throw OptimisticLockException::lockFailed(Category::class);
                }
            }

            $count = $this->entries->countIn($category);
            if ($count !== $expectedCount) {
                throw OptimisticLockException::lockFailed(Category::class);
            }
            if ($count > 0) {
                if (null === $replacement) {
                    throw new UserFacingError('Choose another category for these entries.');
                }
                if ($count !== $this->entries->reassignCategory($category, $replacement)) {
                    throw OptimisticLockException::lockFailed(Category::class);
                }
            }

            $this->entities->remove($category);
            $this->entities->flush();
        });
    }
}
