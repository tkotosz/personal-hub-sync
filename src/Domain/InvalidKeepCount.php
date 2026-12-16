<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A number that is no keep count: under 1 or over 1000. */
final readonly class InvalidKeepCount implements DomainError
{
    #[NoThrow]
    public function __construct(public int $count)
    {
    }
}
