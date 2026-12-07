<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

use Cms89\Cms\Shared\Error\UserFacingError;

class Category
{
    private readonly string $id;

    private string $name;

    private string $nameKey;

    private int $version = 1;

    public function __construct(string $name)
    {
        $this->id = bin2hex(random_bytes(16));
        $this->rename($name);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function rename(string $name): void
    {
        if ('' === trim($name) || mb_strlen($name) > 100) {
            throw new UserFacingError('Enter a category name of up to 100 characters.');
        }
        $this->name = $name;
        $this->nameKey = self::key($name);
    }

    public static function key(string $name): string
    {
        return hash('sha256', $name);
    }
}
