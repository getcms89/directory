<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

/** Someone else changed the entry or category since it was loaded. */
final class DirectoryConflict extends \RuntimeException
{
}
