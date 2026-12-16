<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A text that is no source's name: not lowercase letters and digits starting with a letter, or too long. */
final readonly class InvalidSourceName implements DomainError
{
    #[NoThrow]
    public function __construct(public string $name)
    {
    }
}
