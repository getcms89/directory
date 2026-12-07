<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

use Cms89\Cms\Shared\Error\UserFacingError;

class Photo
{
    private readonly string $id;

    public function __construct(
        private readonly Entry $entry,
        private readonly string $assetId,
        private string $alt,
        private int $position,
        private readonly string $credit = '',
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
