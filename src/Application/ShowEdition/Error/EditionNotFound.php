<?php

declare(strict_types=1);

namespace App\Application\ShowEdition\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** There is no edition of that day, or none at all yet. */
final readonly class EditionNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public ?string $day)
    {
    }
}
