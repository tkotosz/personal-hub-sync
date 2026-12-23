<?php

declare(strict_types=1);

namespace App\Application\ChooseReleaseName\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Nothing was uploaded under this name lately. */
final readonly class ReleaseNameNotSeen implements DomainError
{
    #[NoThrow]
    public function __construct(public string $name)
    {
    }
}
