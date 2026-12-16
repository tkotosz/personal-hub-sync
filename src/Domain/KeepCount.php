<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** How many of a source's items are kept, the newest: 1 to 1000. */
final readonly class KeepCount
{
    public const int MAX = 1000;

    /** @param int<1, self::MAX> $count */
    #[NoThrow]
    private function __construct(private int $count)
    {
    }

    /** The count, or why it is not one. */
    #[NoThrow]
    public static function from(int $count): self|InvalidKeepCount
    {
        return $count >= 1 && $count <= self::MAX ? new self($count) : new InvalidKeepCount($count);
    }

    /** @return int<1, self::MAX> */
    #[NoThrow]
    public function count(): int
    {
        return $this->count;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->count === $other->count;
    }
}
