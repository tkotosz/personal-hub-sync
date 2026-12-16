<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The hub's files, the service's own folder (`sync/`). It can be out of reach: that throws. */
interface Files
{
    /**
     * Writes a file (replacing one at the same path).
     *
     * @param non-empty-string $path from the files' root, `sync/…`
     * @throws RuntimeException files is out of reach
     */
    public function save(string $path, string $bytes, string $mediaType): SavedFile;
}
