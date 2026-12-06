<?php

declare(strict_types=1);

namespace Cms89\Directory\Application;

use Cms89\Directory\Domain\Entries;
use Cms89\Directory\Domain\Entry;
use Cms89\Directory\Domain\OwnershipInvitations;

final readonly class DeleteEntry
{
    public function __construct(
        private UnitOfWork $work,
        private OwnershipInvitations $invitations,
        private Entries $entries,
    ) {
    }

    public function __invoke(Entry $entry, int $version): void
    {
        $this->work->run(function () use ($entry, $version): void {
            $this->entries->lock($entry, $version);
            $this->invitations->revoke($entry);
            $this->entries->remove($entry);
        });
    }
}
