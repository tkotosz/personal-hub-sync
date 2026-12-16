<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A text that is no note's: empty, only spaces, or longer than 500 characters. */
final readonly class InvalidText implements DomainError
{
    #[NoThrow]
    public function __construct(public string $text)
    {
    }
}
