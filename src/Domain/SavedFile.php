<?php

declare(strict_types=1);

namespace App\Domain;

/** A file kept in the hub's files: its id and path there. */
final readonly class SavedFile
{
    /**
     * @param non-empty-string $id
     * @param non-empty-string $path
     */
    public function __construct(public string $id, public string $path)
    {
    }
}
