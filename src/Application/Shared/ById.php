<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** The command of a use case about one thing: its id. */
final readonly class ById
{
    public function __construct(public string $id)
    {
    }
}
