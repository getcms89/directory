<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

use App\Shared\Error\UserFacingError;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plugin_directory_photos')]
#[ORM\Index(name: 'directory_photo_asset', columns: ['asset_id'])]
#[ORM\Index(name: 'directory_photo_entry', columns: ['entry_slug'])]
class Photo
{
    #[ORM\Id]
    #[ORM\Column(length: 32)]
    private readonly string $id;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Entry::class, inversedBy: 'photos')]
        #[ORM\JoinColumn(name: 'entry_slug', referencedColumnName: 'slug', nullable: false, onDelete: 'CASCADE')]
        private readonly Entry $entry,
        #[ORM\Column(length: 69)]
        private readonly string $assetId,
        #[ORM\Column(length: 255)]
        private string $alt,
        #[ORM\Column]
        private int $position,
        #[ORM\Column(length: 180)]
        private readonly string $credit = '',
        #[ORM\Column(length: 2048, nullable: true)]
        private readonly ?string $creditUrl = null,
    ) {
        if (!preg_match('/\A[a-f0-9]{64}\.(?:jpg|png|webp)\z/', $assetId) || mb_strlen($alt) > 255 || mb_strlen($credit) > 180
            || (null !== $creditUrl && (strlen($creditUrl) > 2048 || !preg_match('~\Ahttps?://~i', $creditUrl) || !filter_var($creditUrl, FILTER_VALIDATE_URL)))) {
            throw new UserFacingError('Choose a valid photo, description and credit.');
        }
        $this->id = bin2hex(random_bytes(16));
    }

    public function reviseDisplay(string $alt, int $position): void
    {
        if (mb_strlen($alt) > 255) {
            throw new UserFacingError('The photo description must be at most 255 characters.');
        }
        $this->alt = $alt;
        $this->position = $position;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function assetId(): string
    {
        return $this->assetId;
    }

    public function alt(): string
    {
        return $this->alt;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function credit(): string
    {
        return $this->credit;
    }

    public function creditUrl(): ?string
    {
        return $this->creditUrl;
    }
}
