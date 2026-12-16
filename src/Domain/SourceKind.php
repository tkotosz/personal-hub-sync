<?php

declare(strict_types=1);

namespace App\Domain;

/** What reads a source: the feed adapter (any RSS or Atom feed, set up as data). */
enum SourceKind: string
{
    case Feed = 'feed';
}
