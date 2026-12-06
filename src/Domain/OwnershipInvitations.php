<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

interface OwnershipInvitations
{
    /** @phpstan-impure Reloads the entry's invitation from storage. */
    public function forEntry(Entry $entry): ?OwnershipInvitation;

    /** Returns the unexpired invitation that the token opens. */
    public function fromToken(#[\SensitiveParameter] string $token): ?OwnershipInvitation;

    /** Adds a new invitation; it is stored when the unit of work completes. */
    public function add(OwnershipInvitation $invitation): void;

    public function remove(OwnershipInvitation $invitation): void;

    /** Removes the entry's invitation, if it has one. */
    public function revoke(Entry $entry): void;
}
