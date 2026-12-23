<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * A movie put on nCore in Hungarian HD, read from the upload's title. Two ways to write one are common:
 * `Paper.Kites.2026.1080p.WEB-DL.H.264.HuN-GROUP` and `Papírsárkányok 1080p`. Where a title ends is not always
 * certain (`Blade Runner 2049 1080p`), so there can be more than one reading.
 */
final readonly class MovieUpload
{
    /** nCore's own category: 720p, 1080p and 4K, spoken in Hungarian */
    private const string CATEGORY = 'Film (HUN HD)';
    private const string PICTURE = '/[\s(\[]+(?:4320p|2160p|1080[pi]|720p|4K|UHD)\b.*$/iu';
    private const string EDITION = '/[\s(\[]+(?:HUN|MULTI|EXTENDED|UNRATED|UNCUT|REMASTERED|REMUX|IMAX|3D|HDR(?:10)?'
        . '|DV|BLU-?RAY|B[DR]-?RIP|WEB(?:-?DL|-?RIP)?|HDTV|DIRECTORS? CUT|DC)\b.*$/iu';

    /** @param non-empty-list<array{string, ?int}> $readings the title, evened out, and the year when it says one */
    private function __construct(
        public string $title,
        public ?string $url,
        public DateTimeImmutable $at,
        private array $readings,
    ) {
    }

    /** The upload, or null when it is no movie in Hungarian HD. */
    public static function from(string $title, ?string $category, ?string $url, DateTimeImmutable $at): ?self
    {
        if ($category !== self::CATEGORY) {
            return null;
        }
        $name = trim(preg_replace('/\s*\[[^\]]*\]$/', '', $title));
        $text = str_contains($name, ' ') ? $name : strtr($name, '._', '  ');
        $long = preg_replace(self::PICTURE, '', $text);
        $short = preg_replace(self::EDITION, '', $long);
        $readings = [[EvenTitle::of($long), null], [EvenTitle::of($short), null]];
        if (preg_match('/^(.+)[\s(\[]+((?:19|20)\d\d)\b/u', $long, $found) === 1) {
            $readings[] = [EvenTitle::of($found[1] ?? ''), (int) ($found[2] ?? 0)];
        }

        return new self($name, $url, $at, $readings);
    }

    /** Whether it is this movie: the very title, with the year one off at most, or a title no other movie has. */
    public function isOf(WaitedMovie $movie): bool
    {
        foreach ($movie->lookedForAs() as $name) {
            foreach ($this->readings as [$title, $year]) {
                if (
                    $title !== '' && $title === EvenTitle::of($name->title)
                    && ($year === null || $movie->year === null ? !$name->shared : abs($movie->year - $year) <= 1)
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
