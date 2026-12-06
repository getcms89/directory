<?php

declare(strict_types=1);

namespace Cms89\Directory\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DirectoryQuery
{
    public function __construct(
        #[Assert\Length(max: 160)]
        public string $directory_q = '',
        #[Assert\Length(max: 100)]
        public string $directory_category = '',
    ) {
    }
}
