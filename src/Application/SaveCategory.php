<?php

declare(strict_types=1);

namespace Cms89\Directory\Application;

use Cms89\Directory\Domain\Categories;
use Cms89\Directory\Domain\Category;
use Cms89\Directory\Domain\DirectoryConflict;

final readonly class SaveCategory
{
    public function __construct(private UnitOfWork $work, private Categories $categories)
    {
    }

    /** Creates a category, or renames one that must still have the given version. */
    public function __invoke(?Category $category, string $name, ?int $version = null): void
    {
        $this->work->run(function () use ($category, $name, $version): void {
            if (null === $category) {
                $this->categories->add(new Category($name));

                return;
            }
            if ($version !== $this->categories->lockVersion($category->id())) {
                throw new DirectoryConflict('The category changed.');
            }
            $category->rename($name);
        });
    }
}
