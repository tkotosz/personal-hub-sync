<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** Why a source's last fetch failed, when, what the owner can do about it, and whether only the owner can. */
final readonly class Problem
{
    public function __construct(
        public DateTimeImmutable $at,
        public string $message,
        public string $whatToDo,
        public bool $ownerMustAct = false,
    ) {
    }
}
