<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plugin_directory_ownership_invitations')]
#[ORM\UniqueConstraint(name: 'directory_invitation_token', columns: ['token_hash'])]
class OwnershipInvitation
{
    #[ORM\Column(length: 254)]
    private string $email;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne]
        #[ORM\JoinColumn(name: 'entry_slug', referencedColumnName: 'slug', nullable: false, onDelete: 'CASCADE')]
        public readonly Entry $entry,
        string $email,
        #[\SensitiveParameter] string $token,
        \DateTimeImmutable $expiresAt,
    ) {
        $this->renew($email, $token, $expiresAt);
    }

    public function renew(string $email, #[\SensitiveParameter] string $token, \DateTimeImmutable $expiresAt): void
    {
        $this->email = strtolower(trim($email));
        $this->tokenHash = hash('sha256', $token);
        $this->expiresAt = $expiresAt;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function matches(#[\SensitiveParameter] string $token, \DateTimeImmutable $now): bool
    {
        return $this->expiresAt > $now && hash_equals($this->tokenHash, hash('sha256', $token));
    }
}
