<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** What a note says: 1 to 500 characters, not only spaces. */
final readonly class NoteText
{
    public const int MAX = 500;

    #[NoThrow]
    private function __construct(private string $text)
    {
    }

    /** The text, or why it is not one. */
    #[NoThrow]
    public static function from(string $text): self|InvalidText
    {
        $length = mb_strlen($text);

        return trim($text) === '' || $length > self::MAX ? new InvalidText($text) : new self($text);
    }

    #[NoThrow]
    public function asString(): string
    {
        return $this->text;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->text === $other->text;
    }
}
