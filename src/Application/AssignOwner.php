<?php

declare(strict_types=1);

namespace Cms89\Directory\Application;

use App\Identity\Contracts\ActiveAccounts;
use App\Shared\Error\UserFacingError;
use Cms89\Directory\Domain\Entry;
use Cms89\Directory\Domain\OwnershipInvitation;
use Cms89\Directory\Infrastructure\Entries;
use Cms89\Directory\Infrastructure\OwnershipInvitations;
use Doctrine\ORM\EntityManagerInterface;

final readonly class AssignOwner
{
    public function __construct(
        private EntityManagerInterface $entities,
        private ActiveAccounts $accounts,
        private OwnershipInvitations $invitations,
        private Entries $entries,
    ) {
    }

    /** Return the token to deliver, or null when an existing account was linked. */
    public function invite(Entry $entry, int $version, string $email): ?string
    {
        return $this->entities->getConnection()->transactional(function () use ($entry, $version, $email): ?string {
            $this->entries->lock($entry, $version);
            if (null !== $id = $this->accounts->idByEmail($email)) {
                $this->link($entry, $id);

                return null;
            }

            $token = bin2hex(random_bytes(32));
            $expires = new \DateTimeImmutable('+7 days');
            $invitation = $this->invitations->forEntry($entry);
            if (null === $invitation) {
                $this->entities->persist(new OwnershipInvitation($entry, $email, $token, $expires));
            } else {
                $invitation->renew($email, $token, $expires);
            }
            $entry->touch();
            $this->entities->flush();

            return $token;
        });
    }

    public function accept(Entry $entry, #[\SensitiveParameter] string $token, string $accountId): void
    {
        $this->withValidInvitation($entry, $token, function (OwnershipInvitation $invitation) use ($entry, $accountId): void {
            if ($accountId !== $this->accounts->idByEmail($invitation->email())) {
                throw new UserFacingError('The invitation is invalid for this account.');
            }

            $this->link($entry, $accountId);
        });
    }

    /** @param \Closure(OwnershipInvitation): void $action */
    public function withValidInvitation(Entry $entry, #[\SensitiveParameter] string $token, \Closure $action): void
    {
        $this->entities->getConnection()->transactional(function () use ($entry, $token, $action): void {
            $this->entries->lock($entry);
            $invitation = $this->invitations->forEntry($entry);
            if (null === $invitation || !$invitation->matches($token, new \DateTimeImmutable())) {
                throw new UserFacingError('This ownership invitation is invalid or expired.');
            }
            $action($invitation);
        });
    }

    public function revoke(Entry $entry, int $version, #[\SensitiveParameter] ?string $token = null): void
    {
        $this->entities->getConnection()->transactional(function () use ($entry, $version, $token): void {
            $this->entries->lock($entry, $version);
            $invitation = $this->invitations->forEntry($entry);
            if (null !== $invitation && (null === $token || $invitation->matches($token, new \DateTimeImmutable()))) {
                $this->entities->remove($invitation);
                $entry->touch();
                $this->entities->flush();
            }
        });
    }

    private function link(Entry $entry, string $id): void
    {
        $entry->administer($id, $entry->published());
        $entry->touch();
        $this->invitations->revoke($entry);
        $this->entities->flush();
    }
}
