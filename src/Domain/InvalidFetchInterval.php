<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A number of seconds that is no fetch interval: under 5 minutes or over 7 days. */
final readonly class InvalidFetchInterval implements DomainError
{
    #[NoThrow]
    public function __construct(public int $seconds)
    {
    }
}
