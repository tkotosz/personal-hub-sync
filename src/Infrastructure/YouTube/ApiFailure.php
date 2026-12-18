<?php

declare(strict_types=1);

namespace App\Infrastructure\YouTube;

use RuntimeException;

/** Internal transport failure. Never carry a response, URL or bearer token across the adapter. */
final class ApiFailure extends RuntimeException
{
    public function __construct(public readonly int $retry = 900, public readonly bool $reconnect = false)
    {
        parent::__construct('Incomplete YouTube response');
    }
}
