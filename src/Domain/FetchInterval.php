<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** How often a source is fetched, in seconds: from 5 minutes to 7 days. */
final readonly class FetchInterval
{
    public const int MIN = 300;
    public const int MAX = 604800;

    /** @param int<self::MIN, self::MAX> $seconds */
    #[NoThrow]
    private function __construct(private int $seconds)
    {
    }

    /** The interval, or why it is not one. */
    #[NoThrow]
    public static function from(int $seconds): self|InvalidFetchInterval
    {
        return $seconds >= self::MIN && $seconds <= self::MAX
            ? new self($seconds)
            : new InvalidFetchInterval($seconds);
    }

    /** @return int<self::MIN, self::MAX> */
    #[NoThrow]
    public function seconds(): int
    {
        return $this->seconds;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->seconds === $other->seconds;
    }
}
