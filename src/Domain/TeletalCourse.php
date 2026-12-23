<?php

declare(strict_types=1);

namespace App\Domain;

/** One course of a dish. `allergens` is null when they are not known for sure, and empty only when there are none. */
final readonly class TeletalCourse
{
    /** @param list<Allergen>|null $allergens */
    public function __construct(
        public string $name,
        public float $kcal,
        public ?TeletalCourseKind $kind,
        public ?string $photo,
        public ?array $allergens,
        public ?string $ingredients,
    ) {
    }
}
