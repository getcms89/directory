<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

/** Another entry or category already uses the same unique slug or name. */
final class DuplicateRecord extends \RuntimeException
{
}
