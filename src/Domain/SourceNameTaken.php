<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A source with that name exists already: names are unique. */
final readonly class SourceNameTaken implements DomainError
{
    #[NoThrow]
    public function __construct(public SourceName $name)
    {
    }
}
