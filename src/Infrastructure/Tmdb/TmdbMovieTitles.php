<?php

declare(strict_types=1);

namespace App\Infrastructure\Tmdb;

use App\Domain\EvenTitle;
use App\Domain\FetchProblem;
use App\Domain\FoundTitles;
use App\Domain\MovieName;
use App\Domain\MovieTitles;
use Psr\Clock\ClockInterface;

/**
 * A movie's titles on TMDB: the Hungarian one, the main and the original one, and those of the countries whose releases
 * are on nCore. Each is then searched for, to know whether another movie has it too. About two requests a movie and one
 * a title.
 */
final readonly class TmdbMovieTitles implements MovieTitles
{
    private const array COUNTRIES = ['HU', 'US', 'GB'];
    private const int MOST_NAMES = 10;

    public function __construct(private TmdbApi $tmdb, private ClockInterface $clock)
    {
    }

    public function of(string $imdbId, array $known): FoundTitles|FetchProblem
    {
        $found = $this->tmdb->get("find/$imdbId", ['external_source' => 'imdb_id']);
        if ($found instanceof FetchProblem) {
            return $found;
        }
        $id = TmdbApi::rows($found, 'movie_results')[0]['id'] ?? null;
        $movie = is_int($id)
            ? $this->tmdb->get("movie/$id", ['append_to_response' => 'translations,alternative_titles'])
            : [];
        if ($movie instanceof FetchProblem) {
            return $movie;
        }
        $hungarian = self::hungarian($movie);
        $names = [];
        foreach (self::unique([...$known, ...self::titles($movie), $hungarian ?? '']) as $title) {
            $shared = $this->hasAnother($title, is_int($id) ? $id : null);
            if ($shared instanceof FetchProblem) {
                return $shared;
            }
            $names[] = new MovieName($title, $shared);
        }
        $year = (int) substr(TmdbApi::text($movie, 'release_date'), 0, 4);

        return new FoundTitles($hungarian, $year === 0 ? null : $year, $names);
    }

    /** Whether a movie other than this one, out already, has the title: only that one can have been uploaded. */
    private function hasAnother(string $title, ?int $id): bool|FetchProblem
    {
        $answer = $this->tmdb->get('search/movie', ['query' => $title, 'language' => 'hu-HU']);
        if ($answer instanceof FetchProblem) {
            return $answer;
        }
        $even = EvenTitle::of($title);
        $today = $this->clock->now()->format('Y-m-d');
        foreach (TmdbApi::rows($answer, 'results') as $movie) {
            $day = TmdbApi::text($movie, 'release_date');
            if (
                ($movie['id'] ?? null) !== $id && $day !== '' && $day <= $today
                && in_array($even, [
                    EvenTitle::of(TmdbApi::text($movie, 'title')),
                    EvenTitle::of(TmdbApi::text($movie, 'original_title')),
                ], true)
            ) {
                return true;
            }
        }

        return false;
    }

    /** @param array<array-key, mixed> $movie */
    private static function hungarian(array $movie): ?string
    {
        $translations = is_array($movie['translations'] ?? null) ? $movie['translations'] : [];
        foreach (TmdbApi::rows($translations, 'translations') as $translation) {
            $data = is_array($translation['data'] ?? null) ? $translation['data'] : [];
            if (($translation['iso_3166_1'] ?? null) === 'HU' && TmdbApi::text($data, 'title') !== '') {
                return TmdbApi::text($data, 'title');
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $movie
     * @return list<string>
     */
    private static function titles(array $movie): array
    {
        $titles = [TmdbApi::text($movie, 'title'), TmdbApi::text($movie, 'original_title')];
        $others = is_array($movie['alternative_titles'] ?? null) ? $movie['alternative_titles'] : [];
        foreach (self::COUNTRIES as $country) {
            foreach (TmdbApi::rows($others, 'titles') as $other) {
                if (($other['iso_3166_1'] ?? null) === $country) {
                    $titles[] = TmdbApi::text($other, 'title');
                }
            }
        }

        return $titles;
    }

    /**
     * @param list<string> $titles
     * @return list<string> without those that differ in punctuation only
     */
    private static function unique(array $titles): array
    {
        $unique = [];
        foreach ($titles as $title) {
            $unique[EvenTitle::of($title)] ??= $title;
        }
        unset($unique['']);

        return array_values(array_slice($unique, 0, self::MOST_NAMES));
    }
}
