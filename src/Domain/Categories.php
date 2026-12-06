<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

interface Categories
{
    public function find(string $id): ?Category;

    public function findByName(string $name): ?Category;

    /** Adds a new category; it is stored when the unit of work completes. */
    public function add(Category $category): void;

    public function remove(Category $category): void;

    /** Locks the stored category until the transaction ends; null when it is gone. */
    public function lockVersion(string $id): ?int;

    /** @return array<string, int> Entries per category ID. */
    public function entryCounts(): array;

    /** @return list<Category> */
    public function all(): array;
}
