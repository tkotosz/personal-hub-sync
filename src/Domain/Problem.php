<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** Why a source's last fetch failed, when, and what the owner can do about it. */
final readonly class Problem
{
    public function __construct(
        public DateTimeImmutable $at,
        public string $message,
        public string $whatToDo,
    ) {
    }
}
