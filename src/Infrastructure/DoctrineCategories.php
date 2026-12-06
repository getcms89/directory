<?php

declare(strict_types=1);

namespace Cms89\Directory\Infrastructure;

use Cms89\Directory\Domain\Categories;
use Cms89\Directory\Domain\Category;
use Cms89\Directory\Domain\Entry;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(Categories::class)]
final readonly class DoctrineCategories implements Categories
{
    public function __construct(private EntityManagerInterface $entities)
    {
    }

    public function find(string $id): ?Category
    {
        return $this->entities->find(Category::class, $id);
    }

    public function findByName(string $name): ?Category
    {
        return $this->entities->getRepository(Category::class)->findOneBy(['nameKey' => Category::key($name)]);
    }

    public function add(Category $category): void
    {
        $this->entities->persist($category);
    }

    public function remove(Category $category): void
    {
        $this->entities->remove($category);
    }

    public function lockVersion(string $id): ?int
    {
        $category = $this->entities->createQuery('SELECT category.version FROM '.Category::class.' category WHERE category.id = :id')
            ->setParameter('id', $id)->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();

        return null === $category ? null : (int) $category['version'];
    }

    /** @return array<string, int> */
    public function entryCounts(): array
    {
        $rows = $this->entities->createQuery(
            'SELECT IDENTITY(entry.category) AS categoryId, COUNT(entry.slug) AS entryCount FROM '.Entry::class.' entry GROUP BY entry.category',
        )->getArrayResult();
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['categoryId']] = (int) $row['entryCount'];
        }

        return $counts;
    }

    /** @return list<Category> */
    public function all(): array
    {
        return $this->entities->getRepository(Category::class)->findBy([], ['name' => 'ASC', 'id' => 'ASC']);
    }
}
