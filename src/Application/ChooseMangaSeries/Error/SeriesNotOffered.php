<?php

declare(strict_types=1);

namespace App\Application\ChooseMangaSeries\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The series is not one of those to choose from for this manga. */
final readonly class SeriesNotOffered implements DomainError
{
    #[NoThrow]
    public function __construct(public int $seriesId)
    {
    }
}
