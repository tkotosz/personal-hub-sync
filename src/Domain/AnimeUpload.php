<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

use function Safe\preg_match;

/**
 * An episode or a movie put on nyaa, read from the upload's title. Only SubsPlease's in 1080p count, so that each
 * episode is there once; a batch of episodes (`(01-12)`) is none.
 */
final readonly class AnimeUpload
{
    private const string TITLE = '/^\[SubsPlease\] (?<name>.+?)(?: - (?<episode>\d+(?:\.\d+)?)(?:v\d+)?)? \(1080p\)/';

    /**
     * @param string $name the anime's name as the upload has it
     * @param ?string $episode null for a movie
     */
    private function __construct(
        public string $title,
        public string $name,
        public ?string $episode,
        public ?string $url,
        public DateTimeImmutable $at,
    ) {
    }

    /** The upload, or null when the title is none of an episode or a movie the hub looks at. */
    public static function from(string $title, ?string $url, DateTimeImmutable $at): ?self
    {
        if (preg_match(self::TITLE, $title, $found) !== 1 || str_contains($title, '[Batch]')) {
            return null;
        }
        $episode = $found['episode'] ?? '';

        return new self($title, $found['name'] ?? '', $episode === '' ? null : self::number($episode), $url, $at);
    }

    /** `07` and `7` are the same episode. */
    private static function number(string $episode): string
    {
        $number = ltrim($episode, '0');

        return $number === '' || $number[0] === '.' ? "0$number" : $number;
    }
}
