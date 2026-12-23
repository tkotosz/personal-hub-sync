<?php

declare(strict_types=1);

namespace App\Domain;

/** What Teletál's page for a dish says: its courses. There are none when the page has no calories, or they don't add up. */
final readonly class TeletalDetails
{
    /** @param list<TeletalCourse> $courses */
    public function __construct(public array $courses)
    {
    }

    /** The calories of the whole dish, or null when they are not known. */
    public function kcal(): ?float
    {
        return $this->courses === []
            ? null
            : round(array_sum(array_map(static fn (TeletalCourse $course): float => $course->kcal, $this->courses)), 1);
    }
}
