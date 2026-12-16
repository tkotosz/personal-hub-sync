<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What reads a source: the feed adapter (any RSS or Atom feed, set up as data; its fetches give
 * items), or a coded adapter (`imdb`: its fetches give exports, files).
 */
enum SourceKind: string
{
    case Feed = 'feed';
    case Imdb = 'imdb';

    /** Whether its fetches give exports (files) rather than items. */
    public function givesExports(): bool
    {
        return $this === self::Imdb;
    }

    /** The connection a source of this kind needs (a provider of its connections.yaml), if any. */
    public function connection(): ?string
    {
        return $this === self::Imdb ? 'imdb' : null;
    }
}
