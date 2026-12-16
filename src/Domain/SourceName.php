<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * A source's name, as rules and tools name it: lowercase letters and digits, starting with a
 * letter, at most 30 characters (`telex`, `hu444`).
 */
final readonly class SourceName
{
    public const int MAX = 30;

    /** @param non-empty-string $name */
    #[NoThrow]
    private function __construct(private string $name)
    {
    }

    /** The name, or why it is not one. */
    #[NoThrow]
    public static function from(string $name): self|InvalidSourceName
    {
        // a pattern that can't fail: false (an error) is never the answer here
        // @phpstan-ignore theCodingMachineSafe.function
        $matches = preg_match('/^[a-z][a-z0-9]{0,' . (self::MAX - 1) . '}\z/', $name);

        return $name !== '' && $matches === 1
            ? new self($name)
            : new InvalidSourceName($name);
    }

    /** @return non-empty-string */
    #[NoThrow]
    public function asString(): string
    {
        return $this->name;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }
}
