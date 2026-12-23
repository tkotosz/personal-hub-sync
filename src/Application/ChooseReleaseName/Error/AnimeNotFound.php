<?php

declare(strict_types=1);

namespace App\Application\ChooseReleaseName\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The anime is not among those kept. */
final readonly class AnimeNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public int $id)
    {
    }
}
