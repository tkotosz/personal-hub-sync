<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Normalizer;

use function Safe\preg_replace;

/**
 * Finds the anime an upload is of, by its name. The name the owner chose comes first, then an anime out around that
 * time that has this title, then one that has it without its season or subtitle (`Glass Comet` for `Glass Comet 2nd
 * Season`). Where several fit, the only series on television among them is meant; else nothing is found: a wrong
 * alert is worse than none.
 */
final readonly class AnimeTitles
{
    /** a shortened title below this length says too little */
    private const int SHORTEST = 6;
    private const string SEASON = '/\s*[:\-]?\s*\b(?:\d+(?i:st|nd|rd|th) (?i:season)|(?i:season|part|cour) \d+|S\d+'
        . '|[IVX]{2,4})\b.*$/';

    /** @var array<int, Anime> */
    private array $anime;
    /** @var array<string, int> by name */
    private array $chosen;
    /** @var array<string, list<int>> by title, evened out */
    private array $byTitle;
    /** @var array<string, list<int>> by shortened title, evened out */
    private array $byShortTitle;

    /**
     * @param list<Anime> $anime
     * @param list<ReleaseName> $names
     */
    public function __construct(array $anime, array $names)
    {
        $byId = [];
        $byTitle = [];
        $byShortTitle = [];
        foreach ($anime as $one) {
            $byId[$one->id] = $one;
            foreach (self::unique(array_map(self::even(...), $one->names)) as $title) {
                $byTitle[$title][] = $one->id;
            }
            $short = [];
            foreach ([$one->title, $one->englishTitle ?? ''] as $title) {
                $short[] = self::even(preg_replace(self::SEASON, '', $title));
                $short[] = self::even(explode(':', $title)[0]);
            }
            foreach (self::unique($short) as $title) {
                if (strlen($title) >= self::SHORTEST) {
                    $byShortTitle[$title][] = $one->id;
                }
            }
        }
        $chosen = [];
        foreach ($names as $name) {
            if ($name->chosen && $name->animeId !== null) {
                $chosen[$name->name] = $name->animeId;
            }
        }
        $this->anime = $byId;
        $this->chosen = $chosen;
        $this->byTitle = $byTitle;
        $this->byShortTitle = $byShortTitle;
    }

    public function find(string $name, DateTimeImmutable $at): ?Anime
    {
        if (isset($this->chosen[$name])) {
            return $this->anime[$this->chosen[$name]] ?? null;
        }
        $title = self::even($name);
        $same = $this->outAround($this->byTitle[$title] ?? [], $at);

        return self::theOne($same === [] ? $this->outAround($this->byShortTitle[$title] ?? [], $at) : $same);
    }

    /**
     * @param list<int> $ids
     * @return list<Anime>
     */
    private function outAround(array $ids, DateTimeImmutable $at): array
    {
        return array_values(array_filter(
            array_map(fn (int $id): Anime => $this->anime[$id], $ids),
            static fn (Anime $anime): bool => $anime->isOutAround($at),
        ));
    }

    /** @param list<Anime> $fitting */
    private static function theOne(array $fitting): ?Anime
    {
        $series = array_values(array_filter($fitting, static fn (Anime $anime): bool => $anime->format === 'tv'));

        return match (true) {
            count($fitting) === 1 => $fitting[0],
            count($series) === 1 => $series[0],
            default => null,
        };
    }

    /** A title without what sites write differently: accents, case, punctuation, how a season is counted. */
    private static function even(string $title): string
    {
        $plain = Normalizer::normalize($title, Normalizer::FORM_KD);
        $title = strtolower(preg_replace('/[^\x20-\x7e]/', '', is_string($plain) ? $plain : $title));

        return preg_replace(
            ['/\b(\d+)(?:st|nd|rd|th) season\b/', '/\bseason (\d+)\b/', '/\bs0*(\d+)\b/', '/\bs1\b/', '/\biii\b/',
                '/\bii\b/', '/[^a-z0-9]/'],
            ['s$1', 's$1', 's$1', '', 's3', 's2', ''],
            $title,
        );
    }

    /**
     * @param list<string> $titles
     * @return list<string>
     */
    private static function unique(array $titles): array
    {
        return array_values(array_unique(array_filter($titles, static fn (string $title): bool => $title !== '')));
    }
}
