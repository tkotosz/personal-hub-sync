<?php

declare(strict_types=1);

namespace App\Domain\Edition;

/** A part of the morning edition, and how many stories it has room for: many feeds in one never push out another. */
enum Section: string
{
    case Hungary = 'hungary';
    case World = 'world';
    case Tech = 'tech';
    case Interests = 'interests';
    case Videos = 'videos';
    case Cinema = 'cinema';

    /** @return int<1, max> */
    public function room(): int
    {
        return match ($this) {
            self::Hungary, self::Videos => 6,
            self::World => 5,
            self::Tech => 4,
            self::Interests, self::Cinema => 3,
        };
    }

    public static function of(Topic $topic): ?self
    {
        return match ($topic) {
            Topic::Hungary => self::Hungary,
            Topic::World => self::World,
            Topic::Tech => self::Tech,
            Topic::Interests => self::Interests,
            Topic::None => null,
        };
    }
}
