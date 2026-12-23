<?php

declare(strict_types=1);

namespace App\Domain;

/** What came out of a manga since the last look: one chapter, or several at once. */
final readonly class NewChapters
{
    /** @param MangaRelease $release the one with the last chapter */
    public function __construct(public int $first, public int $last, public MangaRelease $release)
    {
    }

    public function text(): string
    {
        return $this->first === $this->last ? "chapter {$this->last}" : "chapters {$this->first}-{$this->last}";
    }
}
