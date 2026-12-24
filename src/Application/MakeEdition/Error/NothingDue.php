<?php

declare(strict_types=1);

namespace App\Application\MakeEdition\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No edition to make now: the day's is there, or its articles still get their meanings. */
final readonly class NothingDue implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
