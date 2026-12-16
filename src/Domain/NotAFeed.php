<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** What only a feed takes (a feed URL, being deleted) asked of a coded source, such as `imdb`. */
final readonly class NotAFeed implements DomainError
{
    #[NoThrow]
    public function __construct(public SourceName $name)
    {
    }
}
