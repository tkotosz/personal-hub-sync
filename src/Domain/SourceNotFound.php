<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No source with the id asked for. */
final readonly class SourceNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
