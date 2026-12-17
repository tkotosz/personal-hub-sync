<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A text that is no feed's URL: not http or https, no host, spaces in it, or too long. */
final readonly class InvalidFeedUrl implements DomainError
{
    #[NoThrow]
    public function __construct(public string $url, public bool $needsConnection = false)
    {
    }
}
