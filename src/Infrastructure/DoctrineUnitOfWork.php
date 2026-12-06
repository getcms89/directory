<?php

declare(strict_types=1);

namespace Cms89\Directory\Infrastructure;

use Cms89\Directory\Application\UnitOfWork;
use Cms89\Directory\Domain\DirectoryConflict;
use Cms89\Directory\Domain\DuplicateRecord;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(UnitOfWork::class)]
final readonly class DoctrineUnitOfWork implements UnitOfWork
{
    public function __construct(private EntityManagerInterface $entities)
    {
    }

    public function run(callable $work): mixed
    {
        try {
            return $this->entities->getConnection()->transactional(function () use ($work): mixed {
                $result = $work();
                $this->entities->flush();

                return $result;
            });
        } catch (OptimisticLockException|RetryableException|ForeignKeyConstraintViolationException $conflict) {
            throw new DirectoryConflict('The directory changed.', previous: $conflict);
        } catch (UniqueConstraintViolationException $duplicate) {
            throw new DuplicateRecord('The slug or name is already in use.', previous: $duplicate);
        }
    }
}
