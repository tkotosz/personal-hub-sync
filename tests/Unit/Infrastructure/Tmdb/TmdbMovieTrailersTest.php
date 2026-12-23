<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Tmdb;

use App\Domain\FetchProblem;
use App\Domain\Trailer;
use App\Infrastructure\Tmdb\TmdbApi;
use App\Infrastructure\Tmdb\TmdbMovieTrailers;
use App\Tests\Support\TestClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Unit tests of the trailers read from TMDB, on a stand-in HTTP client (made-up videos in the shape of its answers). */
final class TmdbMovieTrailersTest extends TestCase
{
    /** @var list<string> TMDB's requests: the path and the query */
    private array $asked = [];

    public function testOfficialTrailersInEnglishAndItsOwnLanguageAndAnyHungarianOneAreFound(): void
    {
        $trailers = $this->tmdb('sv', [
            self::video('made-up-001'),
            self::video('made-up-002', ['iso_639_1' => 'sv', 'name' => '']),
            self::video('made-up-003', ['iso_639_1' => 'hu', 'official' => false]),
            self::video('made-up-004', ['type' => 'Teaser']),
            self::video('made-up-005', ['official' => false]),
            self::video('made-up-006', ['site' => 'Vimeo']),
            self::video('made-up-007', ['iso_639_1' => 'de']),
            self::video('made-up-008', ['published_at' => '']),
            self::video('"><script>x'),
        ])->of('tt9000001');

        $at = new DateTimeImmutable('2026-11-01T14:00:00.000Z');
        self::assertEquals([
            new Trailer('made-up-001', 'Official Trailer', 'en', $at, false),
            new Trailer('made-up-002', 'Trailer', 'sv', $at, false),
            new Trailer('made-up-003', 'Official Trailer', 'hu', $at, true),
        ], $trailers);
        self::assertSame([
            'find/tt9000001?external_source=imdb_id',
            'movie/7/videos?include_video_language=en,hu,sv',
        ], array_map(rawurldecode(...), $this->asked));
    }

    public function testAHungarianMoviesTrailerIsNoDubAndHasToBeOfficial(): void
    {
        $trailers = $this->tmdb('hu', [
            self::video('made-up-001', ['iso_639_1' => 'hu']),
            self::video('made-up-002', ['iso_639_1' => 'hu', 'official' => false]),
        ])->of('tt9000001');

        self::assertEquals([
            new Trailer('made-up-001', 'Official Trailer', 'hu', new DateTimeImmutable('2026-11-01T14:00:00Z'), false),
        ], $trailers);
    }

    public function testAMovieTmdbDoesNotKnowHasNone(): void
    {
        self::assertSame([], $this->tmdb(null, [])->of('tt9000001'));
        self::assertCount(1, $this->asked);
    }

    public function testAFailureIsAProblem(): void
    {
        self::assertInstanceOf(FetchProblem::class, $this->tmdb('en', null)->of('tt9000001'));
    }

    /**
     * @param array<string, bool|string> $but
     * @return array<string, bool|string>
     */
    private static function video(string $key, array $but = []): array
    {
        return [...[
            'key' => $key, 'name' => 'Official Trailer', 'site' => 'YouTube', 'type' => 'Trailer', 'official' => true,
            'iso_639_1' => 'en', 'published_at' => '2026-11-01T14:00:00.000Z',
        ], ...$but];
    }

    /**
     * @param ?string $language the movie's own; null: TMDB does not know the movie
     * @param ?list<array<string, bool|string>> $videos null: TMDB fails
     */
    private function tmdb(?string $language, ?array $videos): TmdbMovieTrailers
    {
        $http = new MockHttpClient(function (string $method, string $url) use ($language, $videos): MockResponse {
            if (str_contains($url, '/connections/tmdb/credential')) {
                return new MockResponse(json_encode(['kind' => 'fields', 'fields' => ['token' => 'made-up-token']]));
            }
            $this->asked[] = str_replace('https://api.themoviedb.org/3/', '', $url);
            if (str_contains($url, '/find/')) {
                $found = $language === null ? [] : [['id' => 7, 'original_language' => $language]];

                return new MockResponse(json_encode(['movie_results' => $found]));
            }

            return $videos === null ? new MockResponse('{}', ['http_code' => 500])
                : new MockResponse(json_encode(['id' => 7, 'results' => $videos]));
        });

        return new TmdbMovieTrailers(
            new TmdbApi($http, new Connections($http, 'service', new TestClock(), 'http://connections:8080')),
        );
    }
}
