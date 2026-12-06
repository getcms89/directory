<?php

declare(strict_types=1);

namespace Cms89\Directory\Contracts;

final readonly class OwnerBusiness
{
    public function __construct(public string $id, public string $slug, public string $name, public string $address)
    {
    }
}
