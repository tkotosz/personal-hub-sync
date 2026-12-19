<?php

declare(strict_types=1);

namespace App\Infrastructure\YouTube;

use RuntimeException;

/**
 * Internal transport failure. Never carry a response, URL or bearer token across the adapter: the
 * reason is a short code of ours (http-500, rate-limited, page-limit), shown on the status screen.
 */
final class ApiFailure extends RuntimeException
{
    /** @param non-empty-string $reason */
    public function __construct(
        public readonly string $reason,
        public readonly int $retry = 900,
        public readonly bool $reconnect = false,
    ) {
        parent::__construct("Incomplete YouTube response ($reason)");
    }
}
