<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No item with the id asked for (never kept, or purged since). */
final readonly class ItemNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
