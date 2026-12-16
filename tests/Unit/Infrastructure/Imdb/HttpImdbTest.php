<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Imdb;

use App\Domain\FetchProblem;
use App\Domain\ImdbCheck;
use App\Domain\ImdbList;
use App\Infrastructure\Imdb\HttpImdb;
use App\Tests\Support\TestClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_decode;
use function Safe\json_encode;

/**
 * Unit tests of the IMDb client on a stand-in HTTP client playing connections and IMDb (made-up
 * answers in the shapes `plans/imdb-spike-findings.md` recorded): what each answer becomes.
 */
final class HttpImdbTest extends TestCase
{
    private const string COOKIE = 'session-id=000-0000000-0000000; at-main=made-up';

    /** @var list<array{string, string, array<mixed>}> the requests: method, URL, options */
    private array $requests = [];

    /** @var list<int> the pauses asked for, in seconds */
    private array $slept = [];

    public function testTheCheckIsOneRequestWithTheCookie(): void
    {
        $imdb = $this->imdb(['Check' => self::checkAnswer(1452)]);

        $check = $imdb->check();

        self::assertInstanceOf(ImdbCheck::class, $check);
        self::assertSame('ls0000001', $check->watchlistId);
        self::assertSame('2026-12-01T10:00:00Z', $check->watchlistModifiedAt);
        self::assertSame(1452, $check->ratingsTotal);
        $imdbRequests = array_values(array_filter(
            $this->requests,
            static fn (array $r): bool => str_contains($r[1], 'imdb.com'),
        ));
        self::assertCount(1, $imdbRequests);
        $headers = json_encode($imdbRequests[0][2]['headers'] ?? []);
        self::assertStringContainsString(json_encode('Cookie: ' . self::COOKIE), $headers);
        self::assertStringContainsString(json_encode('x-amzn-sessionid: 000-0000000-0000000'), $headers);
    }

    public function testTheDigestChangesWithAScore(): void
    {
        $a = $this->imdb(['Check' => self::checkAnswer(1452, 8)])->check();
        $b = $this->imdb(['Check' => self::checkAnswer(1452, 9)])->check();

        self::assertInstanceOf(ImdbCheck::class, $a);
        self::assertInstanceOf(ImdbCheck::class, $b);
        self::assertNotSame($a->ratingsDigest, $b->ratingsDigest);
    }

    public function testARefusedLoginIsAProblemForTheOwner(): void
    {
        $check = $this->imdb(['Check' => new MockResponse('{}', ['http_code' => 401])])->check();

        self::assertInstanceOf(FetchProblem::class, $check);
        self::assertTrue($check->ownerMustAct);
        self::assertStringStartsWith('IMDb refused the login', $check->message);
    }

    public function testNoConnectionIsAProblemForTheOwner(): void
    {
        $check = $this->imdb([], new MockResponse('{"error": "not_granted"}', ['http_code' => 409]))->check();

        self::assertInstanceOf(FetchProblem::class, $check);
        self::assertTrue($check->ownerMustAct);
        self::assertSame('No IMDb login for sync (not_granted)', $check->message);
    }

    public function testAnAnswerWithoutTheWatchlistIsAChangedApi(): void
    {
        $check = $this->imdb(['Check' => new MockResponse('{"data": {"predefinedList": null}}')])->check();

        self::assertInstanceOf(FetchProblem::class, $check);
        self::assertFalse($check->ownerMustAct);
        self::assertStringStartsWith("IMDb's website API answered unexpectedly", $check->message);
    }

    public function testAnExportIsStartedWaitedForAndDownloaded(): void
    {
        $started = gmdate('Y-m-d\TH:i:s.000\Z');
        $imdb = $this->imdb([
            'StartRatingsExport' => self::started('createRatingsExport'),
            'YourExports' => [
                self::exports('RATINGS', 'PROCESSING', $started),
                self::exports('RATINGS', 'READY', $started),
            ],
            'download' => new MockResponse("Const,Your Rating\ntt0000001,8\n"),
        ]);

        $csv = $imdb->export(ImdbList::Ratings, new ImdbCheck('ls0000001', '', 1, 'digest'));

        self::assertSame("Const,Your Rating\ntt0000001,8\n", $csv);
        self::assertSame([2, 4], $this->slept);
        $download = $this->requests[count($this->requests) - 1] ?? ['', '', []];
        self::assertSame('https://exports.example/ratings.csv', $download[1]);
        $sent = json_encode($download[2]['headers'] ?? []);
        self::assertStringNotContainsString(self::COOKIE, $sent, 'no cookie to S3');
    }

    public function testTheWatchlistExportNamesTheList(): void
    {
        $started = gmdate('Y-m-d\TH:i:s.000\Z');
        $imdb = $this->imdb([
            'StartListExport' => self::started('createListExport'),
            'YourExports' => [self::exports('LIST', 'READY', $started)],
            'download' => new MockResponse("Position,Const\n1,tt0000002\n"),
        ]);

        self::assertSame(
            "Position,Const\n1,tt0000002\n",
            $imdb->export(ImdbList::Watchlist, new ImdbCheck('ls0000001', '', 1, 'digest')),
        );
        $start = array_values(array_filter($this->requests, static fn (array $r): bool => str_contains(
            is_string($r[2]['body'] ?? null) ? $r[2]['body'] : '',
            'StartListExport',
        )));
        self::assertCount(1, $start);
        $body = is_string($start[0][2]['body'] ?? null) ? $start[0][2]['body'] : '';
        self::assertStringContainsString('"listId":"ls0000001"', $body);
    }

    public function testAnExportThatIsNotReadyInTenMinutesIsAProblem(): void
    {
        $started = gmdate('Y-m-d\TH:i:s.000\Z');
        $imdb = $this->imdb([
            'StartRatingsExport' => self::started('createRatingsExport'),
            'YourExports' => array_fill(0, 20, self::exports('RATINGS', 'PROCESSING', $started)),
        ]);

        $csv = $imdb->export(ImdbList::Ratings, new ImdbCheck('ls0000001', '', 1, 'digest'));

        self::assertEquals(new FetchProblem(
            "IMDb's ratings export was not ready after 10 minutes",
            'Nothing, if it passes: the next fetch tries again.',
        ), $csv);
        self::assertLessThanOrEqual(660, array_sum($this->slept));
    }

    public function testADownloadThatIsNoCsvIsAProblem(): void
    {
        $started = gmdate('Y-m-d\TH:i:s.000\Z');
        $imdb = $this->imdb([
            'StartRatingsExport' => self::started('createRatingsExport'),
            'YourExports' => [self::exports('RATINGS', 'READY', $started)],
            'download' => new MockResponse('<html>Access denied</html>'),
        ]);

        $csv = $imdb->export(ImdbList::Ratings, new ImdbCheck('ls0000001', '', 1, 'digest'));

        self::assertInstanceOf(FetchProblem::class, $csv);
        self::assertSame("IMDb's website API answered unexpectedly: the ratings export is no IMDb CSV", $csv->message);
    }

    /**
     * The client on a stand-in: connections gives the cookie (or `$connections`), IMDb answers by
     * operation (a list answers in turn), the export's file answers `download`.
     *
     * @param array<string, MockResponse|list<MockResponse>> $answers
     */
    private function imdb(array $answers, ?MockResponse $connections = null): HttpImdb
    {
        $this->requests = [];
        $this->slept = [];
        $answer = function (string $method, string $url, array $options) use (&$answers, $connections): MockResponse {
            $this->requests[] = [$method, $url, $options];
            if (str_contains($url, '/connections/imdb/credential')) {
                return $connections
                    ?? new MockResponse(json_encode(['kind' => 'fields', 'fields' => ['cookie' => self::COOKIE]]));
            }
            if (str_starts_with($url, 'https://exports.example/')) {
                return self::next($answers, 'download');
            }
            $body = is_string($options['body'] ?? null) ? json_decode($options['body'], true) : null;
            $operation = is_array($body) && is_string($body['operationName'] ?? null)
                ? $body['operationName']
                : (str_contains($url, 'operationName=YourExports') ? 'YourExports' : '?');

            return self::next($answers, $operation);
        };
        $http = new MockHttpClient($answer);

        return new HttpImdb(
            $http,
            new Connections($http, 'service-token', new TestClock(), 'http://connections:8080'),
            function (int $seconds): void {
                $this->slept[] = $seconds;
            },
        );
    }

    /** @param array<string, MockResponse|list<MockResponse>> $answers */
    private static function next(array &$answers, string $operation): MockResponse
    {
        $answer = $answers[$operation]
            ?? new MockResponse('{"errors": [{"message": "unexpected ' . $operation . '"}]}');
        if (is_array($answer)) {
            $first = array_shift($answer);
            $answers[$operation] = $answer;

            return $first ?? new MockResponse('{"errors": [{"message": "no more answers"}]}');
        }

        return $answer;
    }

    private static function started(string $mutation): MockResponse
    {
        return new MockResponse(json_encode(['data' => [$mutation => ['status' => ['id' => 'PROCESSING']]]]));
    }

    private static function checkAnswer(int $total, int $score = 8): MockResponse
    {
        return new MockResponse(json_encode(['data' => [
            'predefinedList' => ['id' => 'ls0000001', 'lastModifiedDate' => '2026-12-01T10:00:00Z'],
            'userRatings' => ['total' => $total, 'edges' => [
                ['node' => [
                    'title' => ['id' => 'tt0000001'],
                    'userRating' => ['value' => $score, 'date' => '2026-12-15T20:00:00.000Z'],
                ]],
            ]],
        ]]));
    }

    private static function exports(string $type, string $status, string $started): MockResponse
    {
        return new MockResponse(json_encode(['data' => ['getExports' => ['edges' => [['node' => [
            'exportType' => $type,
            'status' => ['id' => $status],
            'startedOn' => $started,
            'resultUrl' => $status === 'READY'
                ? 'https://exports.example/' . ($type === 'RATINGS' ? 'ratings' : 'list') . '.csv'
                : null,
        ]]]]]]));
    }
}
