<?php

declare(strict_types=1);

namespace App\Application\MakeEdition\Data;

use App\Domain\Edition\EditionDay;
use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** An edition to make now. */
final readonly class DueEdition
{
    #[NoThrow]
    public function __construct(public EditionDay $day, public DateTimeImmutable $now)
    {
    }
}
