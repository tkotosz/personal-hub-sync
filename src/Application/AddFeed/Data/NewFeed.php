<?php

declare(strict_types=1);

namespace App\Application\AddFeed\Data;

/** The command: a feed to follow, as asked for. */
final readonly class NewFeed
{
    public function __construct(
        public string $name,
        public string $url,
        public int $fetchEverySeconds,
        public int $keep,
    ) {
    }
}
