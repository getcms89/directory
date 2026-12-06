<?php

declare(strict_types=1);

namespace Cms89\Directory\Application;

use Cms89\Directory\Domain\Entry;
use Cms89\Directory\Infrastructure\Entries;
use Cms89\Directory\Infrastructure\OwnershipInvitations;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DeleteEntry
{
    public function __construct(
        private EntityManagerInterface $entities,
        private OwnershipInvitations $invitations,
        private Entries $entries,
    ) {
    }

    public function __invoke(Entry $entry, int $version): void
    {
        $this->entities->getConnection()->transactional(function () use ($entry, $version): void {
            $this->entries->lock($entry, $version);
            $this->invitations->revoke($entry);
            $this->entities->remove($entry);
            $this->entities->flush();
        });
    }
}
