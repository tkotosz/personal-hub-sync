<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A line of Teletál's menu that can be ordered on a day (1: Monday, 7: Sunday): a dish, or a set menu (no type) whose
 * name lists its courses. The spreadsheet has prices for the weekend, but no names: such a line is called by its menu.
 */
final readonly class TeletalDish
{
    public function __construct(
        public int $day,
        public string $code,
        public string $name,
        public bool $named,
        public int $price,
        public string $category,
        public string $menuName,
        public ?TeletalDishType $type,
    ) {
    }
}
