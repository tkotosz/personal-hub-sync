<?php

declare(strict_types=1);

namespace App\Domain;

/** A folder of the hub's files that holds an export: its id in Drive, its path in files, when it was made. */
final readonly class TakeoutFolder
{
    /**
     * @param non-empty-string $id
     * @param non-empty-string $path
     * @param non-empty-string $madeAt as Drive writes it (`2027-01-20T06:00:00.000Z`)
     */
    public function __construct(public string $id, public string $path, public string $madeAt)
    {
    }
}
