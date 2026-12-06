<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class EntryData
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 160)]
        public string $name = '',
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public string $category = '',
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $address = '',
        #[Assert\NotBlank]
        #[Assert\Length(max: 3000)]
        public string $description = '',
        #[Assert\Length(max: 2048)]
        #[Assert\Url(protocols: ['http', 'https'])]
        public ?string $website = null,
        #[Assert\Length(max: 2048)]
        #[Assert\Url(protocols: ['http', 'https'])]
        public ?string $source = null,
        #[Assert\Length(max: 2048)]
        #[Assert\Url(protocols: ['http', 'https'])]
        public ?string $instagram = null,
        #[Assert\Length(max: 2048)]
        #[Assert\Url(protocols: ['http', 'https'])]
        public ?string $facebook = null,
        #[Assert\Range(min: -85, max: 85)]
        public ?float $latitude = null,
        #[Assert\Range(min: -180, max: 180)]
        public ?float $longitude = null,
        #[Assert\Length(max: 50)]
        #[Assert\Regex('/\A\+?[0-9(). -]*[0-9][0-9(). -]*\z/')]
        public ?string $phone = null,
        #[Assert\Length(max: 1000)]
        public ?string $hours = null,
        #[Assert\Length(max: 20000)]
        public ?string $descriptionDocument = null,
    ) {
    }

    #[Assert\Callback]
    public function validateCoordinates(ExecutionContextInterface $context): void
    {
        if ((null === $this->latitude) !== (null === $this->longitude)) {
            $context->buildViolation('Enter both coordinates or leave both empty.')->atPath('latitude')->addViolation();
        }
    }
}
