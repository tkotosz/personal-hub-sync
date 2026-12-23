<?php

declare(strict_types=1);

namespace App\Infrastructure\Tmdb;

use App\Domain\FetchProblem;
use App\Domain\MovieTrailers;
use App\Domain\Trailer;
use Exception;
use Safe\DateTimeImmutable;

use function Safe\preg_match;

/** A movie's trailers as TMDB lists them; the videos themselves are on YouTube. Two requests a movie. */
final readonly class TmdbMovieTrailers implements MovieTrailers
{
    private const string ENGLISH = 'en';
    private const string HUNGARIAN = 'hu';

    public function __construct(private TmdbApi $tmdb)
    {
    }

    public function of(string $imdbId): array|FetchProblem
    {
        $found = $this->tmdb->get("find/$imdbId", ['external_source' => 'imdb_id']);
        if ($found instanceof FetchProblem) {
            return $found;
        }
        $movie = TmdbApi::rows($found, 'movie_results')[0] ?? [];
        $id = $movie['id'] ?? null;
        if (!is_int($id)) {
            return [];
        }
        $own = TmdbApi::text($movie, 'original_language');
        $languages = array_values(array_unique([self::ENGLISH, self::HUNGARIAN, ...($own === '' ? [] : [$own])]));
        $answer = $this->tmdb->get("movie/$id/videos", ['include_video_language' => implode(',', $languages)]);
        if ($answer instanceof FetchProblem) {
            return $answer;
        }
        $trailers = [];
        foreach (TmdbApi::rows($answer, 'results') as $video) {
            $trailer = self::trailer($video, $languages, $own);
            if ($trailer !== null) {
                $trailers[] = $trailer;
            }
        }

        return $trailers;
    }

    /**
     * @param array<array-key, mixed> $video
     * @param list<string> $languages
     */
    private static function trailer(array $video, array $languages, string $own): ?Trailer
    {
        $key = TmdbApi::text($video, 'key');
        $language = TmdbApi::text($video, 'iso_639_1');
        $dub = $language === self::HUNGARIAN && $own !== self::HUNGARIAN;
        if (
            TmdbApi::text($video, 'type') !== 'Trailer' || TmdbApi::text($video, 'site') !== 'YouTube'
            || !in_array($language, $languages, true) || (!$dub && ($video['official'] ?? null) !== true)
            || $key === '' || preg_match('/^[a-zA-Z0-9_-]{11}$/D', $key) !== 1
        ) {
            return null;
        }
        try {
            $at = new DateTimeImmutable(TmdbApi::text($video, 'published_at') ?: 'no time');
        } catch (Exception) {
            return null;
        }

        return new Trailer($key, TmdbApi::text($video, 'name') ?: 'Trailer', $language, $at, $dub);
    }
}
