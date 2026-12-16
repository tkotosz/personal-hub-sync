<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Files;
use App\Domain\SavedFile;

/** The hub's files in memory: for the application tests (`saved`: what was written, by path). */
final class InMemoryFiles implements Files
{
    /** @var array<string, string> the bytes written, by path */
    public array $saved = [];

    public function save(string $path, string $bytes, string $mediaType): SavedFile
    {
        $this->saved[$path] = $bytes;

        return new SavedFile('file-' . count($this->saved), $path);
    }
}
