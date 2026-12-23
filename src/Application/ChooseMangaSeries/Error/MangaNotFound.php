<?php

declare(strict_types=1);

namespace App\Application\ChooseMangaSeries\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The manga is not among those being read. */
final readonly class MangaNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public int $id)
    {
    }
}
