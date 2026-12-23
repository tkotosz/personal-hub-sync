<?php

declare(strict_types=1);

namespace App\Infrastructure\Tmdb;

use App\Domain\FetchProblem;
use JsonException;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\json_decode;

/** TMDB's API v3 asked about one movie, with the token of the `tmdb` connection, and its answers read. */
final readonly class TmdbApi
{
    private const string API = 'https://api.themoviedb.org/3/';

    public function __construct(private HttpClientInterface $http, private Connections $connections)
    {
    }

    /**
     * @param array<string, string> $query
     * @return array<array-key, mixed>|FetchProblem
     */
    public function get(string $path, array $query): array|FetchProblem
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
    public static function rows(array $data, string $name): array
    {
        return array_values(array_filter(is_array($data[$name] ?? null) ? $data[$name] : [], is_array(...)));
    }

    /** @param array<array-key, mixed> $data */
    public static function text(array $data, string $name): string
    {
        return is_string($data[$name] ?? null) ? trim($data[$name]) : '';
    }
}
