<?php

declare(strict_types=1);

namespace App\Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** A clock the tests move: it stays where it was put, 2026-12-16 08:00 UTC at first, until moved on (`pass()`). */
final class TestClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new SafeDateTimeImmutable('2026-12-16T08:00:00Z');
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function pass(int $seconds): void
    {
        $this->now = $this->now->modify("+$seconds seconds");
    }
}
