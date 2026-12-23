<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Tmdb;

use App\Domain\FetchProblem;
use App\Domain\FoundTitles;
use App\Domain\MovieName;
use App\Infrastructure\Tmdb\TmdbApi;
use App\Infrastructure\Tmdb\TmdbMovieTitles;
use App\Tests\Support\TestClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\parse_url;

/**
 * Unit tests of the titles read from TMDB, on a stand-in HTTP client playing connections and TMDB's API v3 (made-up
 * movies in the shape of its answers).
 */
final class TmdbMovieTitlesTest extends TestCase
{
    /** @var list<string> TMDB's requests: the path and the query */
    private array $asked = [];

    public function testTheTitlesOfHungaryAndOfNCoresUploadsAreFound(): void
    {
        $titles = $this->tmdb([
            'find/tt9000001' => ['movie_results' => [['id' => 7]], 'tv_results' => []],
            'movie/7' => [
                'id' => 7, 'title' => 'Paper Kites', 'original_title' => 'Papierdrachen',
                'release_date' => '2026-10-01',
                'translations' => ['translations' => [
                    ['iso_3166_1' => 'DE', 'data' => ['title' => 'Drachen aus Papier']],
                    ['iso_3166_1' => 'HU', 'data' => ['title' => 'Papírsárkányok']],
                ]],
                'alternative_titles' => ['titles' => [
                    ['iso_3166_1' => 'FR', 'title' => 'Cerfs-volants'],
                    ['iso_3166_1' => 'US', 'title' => 'Kites of Paper'],
                    ['iso_3166_1' => 'GB', 'title' => 'Paper kites!'],
                ]],
            ],
            // itself, one not out yet, one with a longer title: none of them is another movie of that title
            'Paper Kites' => ['results' => [
                self::searched(7, 'Papírsárkányok', 'Paper Kites', '2026-10-01'),
                self::searched(8, 'Paper Kites', 'Paper Kites', '2028-01-01'),
                self::searched(9, 'Paper Kites', 'Paper Kites', ''),
                self::searched(10, 'Paper Kites 2', 'x', '2001-01-01'),
            ]],
            'Papírsárkányok' => ['results' => [
                self::searched(11, 'Papírsárkányok', 'x', '1974-01-01'),
            ]],
            'Kites of Paper' => ['results' => [
                self::searched(12, 'x', 'Kites of paper', '1999-01-01'),
            ]],
        ])->of('tt9000001', ['Paper Kites']);

        self::assertEquals(new FoundTitles('Papírsárkányok', 2026, [
            new MovieName('Paper Kites', false),
            new MovieName('Papierdrachen', false),
            new MovieName('Kites of Paper', true),
            new MovieName('Papírsárkányok', true),
        ]), $titles);
        self::assertSame('find/tt9000001?external_source=imdb_id', $this->asked[0]);
        self::assertSame('search/movie?query=Paper%20Kites&language=hu-HU', $this->asked[2]);
    }

    public function testAMovieTmdbDoesNotKnowKeepsItsOwnTitles(): void
    {
        $titles = $this->tmdb(['find/tt9000001' => ['movie_results' => []]])->of('tt9000001', ['Paper Kites', '紙']);

        self::assertEquals(new FoundTitles(null, null, [new MovieName('Paper Kites', false)]), $titles);
    }

    /** @return iterable<string, array{MockResponse, string, bool}> */
    public static function failures(): iterable
    {
        yield 'refused' => [new MockResponse('{}', ['http_code' => 401]), 'Missing or rejected TMDB credential', true];
        yield 'too often' => [new MockResponse('{}', ['http_code' => 429]), 'TMDB answered HTTP 429', false];
        yield 'down' => [new MockResponse('', ['error' => 'secret in here']), 'TMDB did not answer', false];
        yield 'no JSON' => [new MockResponse('<html>'), 'TMDB did not answer', false];
    }

    #[DataProvider('failures')]
    public function testAFailureIsAProblemWithoutDetails(MockResponse $answer, string $message, bool $owner): void
    {
        $problem = $this->tmdb(['find/tt9000001' => $answer])->of('tt9000001', []);

        self::assertInstanceOf(FetchProblem::class, $problem);
        self::assertSame([$message, $owner], [$problem->message, $problem->ownerMustAct]);
    }

    /** @return array<string, int|string> */
    private static function searched(int $id, string $title, string $original, string $day): array
    {
        return ['id' => $id, 'title' => $title, 'original_title' => $original, 'release_date' => $day];
    }

    /** @param array<string, MockResponse|array<string, mixed>> $answers by path, a search's by the title */
    private function tmdb(array $answers): TmdbMovieTitles
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($answers): MockResponse {
            if (str_contains($url, '/connections/tmdb/credential')) {
                return new MockResponse(json_encode(['kind' => 'fields', 'fields' => ['token' => 'made-up-token']]));
            }
            self::assertContains('Authorization: Bearer made-up-token', (array) ($options['headers'] ?? []));
            $path = str_replace('https://api.themoviedb.org/3/', '', $url);
            $this->asked[] = $path;
            $query = [];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $asked = is_string($query['query'] ?? null) ? $query['query'] : explode('?', $path)[0];
            $answer = $answers[$asked] ?? ['results' => []];

            return $answer instanceof MockResponse ? $answer : new MockResponse(json_encode($answer));
        });
        $clock = new TestClock();

        return new TmdbMovieTitles(
            new TmdbApi($http, new Connections($http, 'service', $clock, 'http://connections:8080')),
            $clock,
        );
    }
}
