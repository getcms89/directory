<?php

declare(strict_types=1);

namespace Cms89\Directory\Infrastructure;

use Cms89\Directory\Domain\Entry;
use Cms89\Directory\Domain\OwnershipInvitation;
use Cms89\Directory\Domain\OwnershipInvitations;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(OwnershipInvitations::class)]
final readonly class DoctrineOwnershipInvitations implements OwnershipInvitations
{
    public function __construct(private EntityManagerInterface $entities)
    {
    }

    public function forEntry(Entry $entry): ?OwnershipInvitation
    {
        return $this->entities->createQuery('SELECT invitation FROM '.OwnershipInvitation::class.' invitation WHERE invitation.entry = :entry')
            ->setParameter('entry', $entry)->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    public function fromToken(#[\SensitiveParameter] string $token): ?OwnershipInvitation
    {
        $invitation = $this->entities->getRepository(OwnershipInvitation::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);

        return $invitation?->matches($token, new \DateTimeImmutable()) ? $invitation : null;
    }

    public function add(OwnershipInvitation $invitation): void
    {
        $this->entities->persist($invitation);
    }

    public function remove(OwnershipInvitation $invitation): void
    {
        $this->entities->remove($invitation);
    }

    public function revoke(Entry $entry): void
    {
        if (null !== $invitation = $this->forEntry($entry)) {
            $this->remove($invitation);
        }
    }
}
