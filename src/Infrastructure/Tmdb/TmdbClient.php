<?php

declare(strict_types=1);

namespace App\Infrastructure\Tmdb;

use App\Domain\FetchProblem;
use DateTimeImmutable;
use Exception;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use RuntimeException;
use stdClass;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\json_decode;
use function Safe\preg_match;
use function Safe\strtotime;

/** A single sequential pass. Only the regional projections leave the client. */
final class TmdbClient
{
    /** the countries TMDB's calendar is for; Hungary's comes from its distributors (`CinemaSchedule`) */
    private const array REGIONS = ['US'];

    private int $remaining;
    private float $deadline;
    private ?FetchProblem $stop = null;
    public ?int $retryAt = null;

    public function __construct(private HttpClientInterface $http, private Connections $connections)
    {
    }

    /** @return array<string, list<array<string,mixed>>|FetchProblem> */
    public function fetch(DateTimeImmutable $start): array
    {
        $this->remaining = 600;
        $this->deadline = microtime(true) + 300;
        $this->retryAt = null;
        $this->stop = null;
        try {
            $token = trim($this->connections->credential('tmdb')->fields['token'] ?? '');
        } catch (NoCredential) {
            $token = '';
        } catch (ConnectionsUnavailable) {
            return array_fill_keys(self::REGIONS, new FetchProblem('Connections unavailable', 'Retry later.'));
        }
        if ($token === '') {
            return array_fill_keys(self::REGIONS, self::credentials());
        }
        $from = $start->format('Y-m-d');
        $until = $start->modify('+29 days')->format('Y-m-d');
        $details = [];
        $result = [];
        foreach (self::REGIONS as $region) {
            if ($this->stop !== null) {
                $result[$region] = $this->stop;
                continue;
            }
            try {
                $films = [];
                foreach ($this->discover($region, $from, $until, $token) as $id) {
                    $details[$id] ??= $this->get("movie/$id", [
                        'append_to_response' => 'release_dates,external_ids',
                    ], $token);
                    $film = self::opening($details[$id], $id, $region, $from, $until);
                    if ($film !== null) {
                        $films[] = $film;
                    }
                }
                usort($films, static fn (array $a, array $b): int =>
                    strcmp($a['day'], $b['day']) ?: strcmp($a['title'], $b['title']) ?: $a['tmdbId'] <=> $b['tmdbId']);
                $result[$region] = $films;
            } catch (Exception) {
                // Transport exceptions and provider payloads are never forwarded or logged.
                $result[$region] = $this->stop ?? new FetchProblem(
                    "TMDB $region did not return a complete calendar.",
                    'Retry later. Check TMDB availability if this continues.',
                );
            }
        }

        return $result;
    }

    private static function credentials(): FetchProblem
    {
        return new FetchProblem(
            'Missing or rejected TMDB credential.',
            'Set the API Read Access Token in Connections and grant TMDB to sync.',
            true,
        );
    }

    /**
     * @param array<string,string|int> $query
     */
    private function get(string $path, array $query, string $token): stdClass
    {
        $seconds = $this->deadline - microtime(true);
        if (--$this->remaining < 0 || $seconds < 1) {
            $this->stop = new FetchProblem('TMDB refresh limit reached.', 'Check the number of releases and retry.');
            throw new RuntimeException();
        }
        $response = $this->http->request('GET', "https://api.themoviedb.org/3/$path", [
            'query' => $query,
            'auth_bearer' => $token,
            'max_redirects' => 0,
            'max_duration' => min(15, $seconds),
        ]);
        $status = $response->getStatusCode();
        if ($status === 401 || $status === 403) {
            // Ask connections again next time: the owner may have replaced the token since.
            $this->connections->forget('tmdb');
            $this->stop = self::credentials();
        } elseif ($status === 429 || isset($response->getHeaders(false)['retry-after'])) {
            $delay = $response->getHeaders(false)['retry-after'][0] ?? '60';
            $this->stop = new FetchProblem('TMDB asked sync to wait.', 'Retry after the provider cooldown.');
            $this->retryAt = time() + 60;
            $this->retryAt = ctype_digit($delay) ? time() + (int) $delay : strtotime($delay);
        }
        if ($status !== 200 || $this->stop !== null) {
            throw new RuntimeException();
        }

        // A JSON object in place of [] must not wipe a good snapshot.
        $data = json_decode($response->getContent(false));
        if (!$data instanceof stdClass) {
            throw new RuntimeException();
        }

        return $data;
    }

    /** @return list<int> */
    private function discover(string $region, string $from, string $until, string $token): array
    {
        $ids = [];
        for ($page = 1;; ++$page) {
            $data = $this->get('discover/movie', [
                'region' => $region, 'release_date.gte' => $from, 'release_date.lte' => $until,
                'with_release_type' => '3|2', 'include_adult' => 'false', 'page' => $page,
            ], $token);
            $pages ??= $data->total_pages ?? null;
            $total ??= $data->total_results ?? null;
            $rows = $data->results ?? null;
            if (
                !is_int($pages) || $pages < 0 || $pages > 500 || !is_int($total) || $total < 0
                || ($data->page ?? null) !== $page || ($data->total_pages ?? null) !== $pages
                || ($data->total_results ?? null) !== $total || !is_array($rows) || !array_is_list($rows)
                || ($rows === [] && ($total !== 0 || $pages > 1)) || ($pages === 0 && $total !== 0)
            ) {
                throw new RuntimeException();
            }
            foreach ($rows as $row) {
                if (!$row instanceof stdClass) {
                    throw new RuntimeException();
                }
                $id = $row->id ?? null;
                if (!is_int($id) || $id < 1) {
                    throw new RuntimeException();
                }
                $ids[$id] = $id;
            }
            if ($page >= $pages) {
                // total_results may count a film TMDB does not send (77 for 76 films in the US on
                // 2026-12-17): every page read is what makes the calendar complete.
                if (count($ids) > $total) {
                    throw new RuntimeException();
                }
                return array_values($ids);
            }
        }
    }

    /**
     * @return array{day:string,title:string,originalTitle:string,tmdbId:int,limited:bool,genres:list<string>,imdbId:?string}|null
     */
    private static function opening(stdClass $data, int $id, string $region, string $from, string $until): ?array
    {
        $external = $data->external_ids ?? null;
        $datesByCountry = $data->release_dates ?? null;
        $countries = $datesByCountry instanceof stdClass ? $datesByCountry->results ?? null : null;
        $title = $data->title ?? null;
        $original = $data->original_title ?? null;
        $genres = $data->genres ?? null;
        if (
            ($data->id ?? null) !== $id || !is_string($title) || trim($title) === '' || !is_string($original)
            || !$external instanceof stdClass || !property_exists($external, 'imdb_id')
            || !is_array($countries) || !array_is_list($countries) || !is_array($genres) || !array_is_list($genres)
        ) {
            throw new RuntimeException();
        }
        $names = [];
        foreach ($genres as $genre) {
            if (!$genre instanceof stdClass || !is_string($genre->name ?? null)) {
                throw new RuntimeException();
            }
            $names[] = $genre->name;
        }
        $days = [];
        foreach ($countries as $country) {
            if (
                !$country instanceof stdClass || !is_string($country->iso_3166_1 ?? null)
                || preg_match('/^[A-Z]{2}\z/', $country->iso_3166_1) !== 1
            ) {
                throw new RuntimeException();
            }
            if ($country->iso_3166_1 !== $region) {
                continue;
            }
            $dates = $country->release_dates ?? null;
            if (!is_array($dates) || !array_is_list($dates)) {
                throw new RuntimeException();
            }
            foreach ($dates as $date) {
                if (!$date instanceof stdClass) {
                    throw new RuntimeException();
                }
                $type = $date->type ?? null;
                $value = $date->release_date ?? null;
                if (!is_int($type) || $type < 1 || $type > 6 || !is_string($value)) {
                    throw new RuntimeException();
                }
                $day = substr($value, 0, 10);
                if (
                    preg_match('/^\d{4}-\d\d-\d\d(?:T|$)/', $value) !== 1
                    || !checkdate((int) substr($day, 5, 2), (int) substr($day, 8), (int) substr($day, 0, 4))
                ) {
                    throw new RuntimeException();
                }
                if (($type === 2 || $type === 3) && $day >= $from && $day <= $until) {
                    $days[$type] = min($day, $days[$type] ?? $day);
                }
            }
        }
        $day = $days[3] ?? $days[2] ?? null;
        $imdb = $external->imdb_id;

        return $day === null ? null : [
            'day' => $day, 'limited' => !isset($days[3]), 'tmdbId' => $id,
            'title' => $title, 'originalTitle' => $original, 'genres' => $names,
            'imdbId' => is_string($imdb) && preg_match('/^tt[0-9]+\z/', $imdb) === 1 ? $imdb : null,
        ];
    }
}
