<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

use function Safe\preg_match;

/**
 * An episode or a movie put on nyaa, read from the upload's title. Only those of the trusted groups in 1080p count:
 * SubsPlease, which may shorten a name, and Erai-raws, which writes it as MyAnimeList does. A batch of episodes
 * (`(01-12)`, `01 ~ 12`) is none.
 */
final readonly class AnimeUpload
{
    private const array TITLES = [
        '/^\[SubsPlease\] (?<name>.+?)(?: - (?<episode>\d+(?:\.\d+)?)(?:v\d+)?)? \(1080p\)/',
        // the language (`(JA)`) is there when an anime is uploaded in several
        '/^\[Erai-raws\] (?<name>.+?)(?: - (?<episode>\d+(?:\.\d+)?)(?:v\d+)?(?: END)?)?(?: \([A-Z]{2}\))? \[1080p\b/',
    ];
    private const string BATCH = '/\[Batch\]|\d ~ \d/';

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
        if (preg_match(self::BATCH, $title) === 1) {
            return null;
        }
        foreach (self::TITLES as $pattern) {
            if (preg_match($pattern, $title, $found) === 1) {
                $episode = $found['episode'] ?? '';
                $number = $episode === '' ? null : self::number($episode);

                return new self($title, $found['name'] ?? '', $number, $url, $at);
            }
        }

        return null;
    }

    /** `07` and `7` are the same episode. */
    private static function number(string $episode): string
    {
        $number = ltrim($episode, '0');

        return $number === '' || $number[0] === '.' ? "0$number" : $number;
    }
}
