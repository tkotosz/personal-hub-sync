<?php

declare(strict_types=1);

namespace App\Infrastructure\Tmdb;

use App\Domain\EvenTitle;
use App\Domain\FetchProblem;
use App\Domain\FoundTitles;
use App\Domain\MovieName;
use App\Domain\MovieTitles;
use JsonException;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\json_decode;

/**
 * A movie's titles on TMDB, with the token of the `tmdb` connection: the Hungarian one, the main and the original one,
 * and those of the countries whose releases are on nCore. Each is then searched for, to know whether another movie
 * has it too. About two requests a movie and one a title.
 */
final readonly class TmdbMovieTitles implements MovieTitles
{
    private const string API = 'https://api.themoviedb.org/3/';
    private const array COUNTRIES = ['HU', 'US', 'GB'];
    private const int MOST_NAMES = 10;

    public function __construct(
        private HttpClientInterface $http,
        private Connections $connections,
        private ClockInterface $clock,
    ) {
    }

    public function of(string $imdbId, array $known): FoundTitles|FetchProblem
    {
        $found = $this->get("find/$imdbId", ['external_source' => 'imdb_id']);
        if ($found instanceof FetchProblem) {
            return $found;
        }
        $id = self::rows($found, 'movie_results')[0]['id'] ?? null;
        $movie = is_int($id)
            ? $this->get("movie/$id", ['append_to_response' => 'translations,alternative_titles'])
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
        $year = (int) substr(self::text($movie, 'release_date'), 0, 4);

        return new FoundTitles($hungarian, $year === 0 ? null : $year, $names);
    }

    /** Whether a movie other than this one, out already, has the title: only that one can have been uploaded. */
    private function hasAnother(string $title, ?int $id): bool|FetchProblem
    {
        $answer = $this->get('search/movie', ['query' => $title, 'language' => 'hu-HU']);
        if ($answer instanceof FetchProblem) {
            return $answer;
        }
        $even = EvenTitle::of($title);
        $today = $this->clock->now()->format('Y-m-d');
        foreach (self::rows($answer, 'results') as $movie) {
            $day = self::text($movie, 'release_date');
            if (
                ($movie['id'] ?? null) !== $id && $day !== '' && $day <= $today
                && in_array($even, [
                    EvenTitle::of(self::text($movie, 'title')),
                    EvenTitle::of(self::text($movie, 'original_title')),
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
        foreach (self::rows($translations, 'translations') as $translation) {
            $data = is_array($translation['data'] ?? null) ? $translation['data'] : [];
            if (($translation['iso_3166_1'] ?? null) === 'HU' && self::text($data, 'title') !== '') {
                return self::text($data, 'title');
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
        $titles = [self::text($movie, 'title'), self::text($movie, 'original_title')];
        $others = is_array($movie['alternative_titles'] ?? null) ? $movie['alternative_titles'] : [];
        foreach (self::COUNTRIES as $country) {
            foreach (self::rows($others, 'titles') as $other) {
                if (($other['iso_3166_1'] ?? null) === $country) {
                    $titles[] = self::text($other, 'title');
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

    /**
     * @param array<string, string> $query
     * @return array<array-key, mixed>|FetchProblem
     */
    private function get(string $path, array $query): array|FetchProblem
    {
        try {
            $token = trim($this->connections->credential('tmdb')->fields['token'] ?? '');
        } catch (NoCredential) {
            $token = '';
        } catch (ConnectionsUnavailable) {
            return new FetchProblem('Connections did not answer', 'The next fetch tries again.');
        }
        if ($token === '') {
            return self::refused();
        }
        try {
            $response = $this->http->request('GET', self::API . $path, [
                'query' => $query,
                'auth_bearer' => $token,
                'max_redirects' => 0,
                'max_duration' => 15,
            ]);
            $status = $response->getStatusCode();
            if ($status === 401 || $status === 403) {
                $this->connections->forget('tmdb');

                return self::refused();
            }
            if ($status !== 200) {
                return new FetchProblem("TMDB answered HTTP $status", 'The next fetch tries again.');
            }
            $answer = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface | JsonException) {
            // no message of theirs: it could have the request in it
            return new FetchProblem('TMDB did not answer', 'The next fetch tries again.');
        }

        return is_array($answer) ? $answer : new FetchProblem('TMDB did not answer', 'The next fetch tries again.');
    }

    private static function refused(): FetchProblem
    {
        return new FetchProblem(
            'Missing or rejected TMDB credential',
            'Set the API Read Access Token in Connections and grant TMDB to sync.',
            true,
        );
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<array<array-key, mixed>>
     */
    private static function rows(array $data, string $name): array
    {
        return array_values(array_filter(is_array($data[$name] ?? null) ? $data[$name] : [], is_array(...)));
    }

    /** @param array<array-key, mixed> $data */
    private static function text(array $data, string $name): string
    {
        return is_string($data[$name] ?? null) ? trim($data[$name]) : '';
    }
}
