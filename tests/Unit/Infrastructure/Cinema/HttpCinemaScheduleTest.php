<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Cinema;

use App\Domain\CinemaEdition;
use App\Domain\FetchProblem;
use App\Infrastructure\Cinema\HttpCinemaSchedule;
use App\Infrastructure\Cinema\ScheduleSheet;
use App\Tests\Support\ScheduleFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Unit tests of fetching the schedule from the distributors' site: which file is read, and what goes wrong there. */
final class HttpCinemaScheduleTest extends TestCase
{
    private const string FILE = 'https://filmforgalmazok.hu/wp-content/uploads/2026/12/Megjelenes-20261217.xls';

    public function testTheNewestPostWithAScheduleIsRead(): void
    {
        $urls = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = "$method $url";

            return count($urls) === 1 ? self::posts() : new MockResponse(self::sheet());
        });

        $edition = new HttpCinemaSchedule($client, new ScheduleSheet())->latest('1@2026-12-10T12:00:00');

        self::assertInstanceOf(CinemaEdition::class, $edition);
        self::assertSame('2@2026-12-17T12:50:00', $edition->id);
        self::assertSame('2026-12-17T11:40:00+00:00', gmdate('c', $edition->publishedAt->getTimestamp()));
        self::assertSame('Moon', $edition->films[0]->originalTitle);
        self::assertSame([
            'GET https://filmforgalmazok.hu/wp-json/wp/v2/posts'
                . '?categories=6&per_page=5&_fields=id,date,modified,content',
            'GET ' . self::FILE,
        ], array_map(urldecode(...), $urls));
    }

    public function testTheKnownEditionIsNotDownloadedAgain(): void
    {
        $client = new MockHttpClient([self::posts()]);

        self::assertNull(new HttpCinemaSchedule($client, new ScheduleSheet())->latest('2@2026-12-17T12:50:00'));
        self::assertSame(1, $client->getRequestsCount());
    }

    /**
     * @param list<MockResponse> $answers
     * @param non-empty-string $message
     */
    #[DataProvider('problems')]
    public function testWhatGoesWrongIsAProblem(array $answers, string $message): void
    {
        $problem = new HttpCinemaSchedule(new MockHttpClient($answers), new ScheduleSheet())->latest(null);

        self::assertInstanceOf(FetchProblem::class, $problem);
        self::assertStringStartsWith($message, $problem->message);
    }

    /** @return iterable<string, array{list<MockResponse>, non-empty-string}> */
    public static function problems(): iterable
    {
        $none = 'The latest posts on filmforgalmazok.hu link no schedule';
        yield 'the site is down' => [
            [new MockResponse([new TransportException('Could not resolve host')])],
            'filmforgalmazok.hu did not answer',
        ];
        yield 'the site refuses' => [
            [new MockResponse('', ['http_code' => 503])],
            'filmforgalmazok.hu answered HTTP 503',
        ];
        yield 'the file is gone' => [
            [self::posts(), new MockResponse('', ['http_code' => 404])],
            'filmforgalmazok.hu answered HTTP 404',
        ];
        yield 'the file leads elsewhere' => [
            [self::posts(), new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['Location: https://other.example/file.xls'],
            ])],
            'filmforgalmazok.hu answered HTTP 302',
        ];
        yield 'the file is huge' => [
            [self::posts(), new MockResponse(array_fill(0, 6, str_repeat('x', 1_000_000)))],
            'The answer of filmforgalmazok.hu is larger than 5 MB',
        ];
        yield 'the file is no schedule' => [
            [self::posts(), new MockResponse('<html></html>')],
            "The cinema schedule can't be read: it is no Excel file (.xls)",
        ];
        yield 'a page in place of posts' => [[new MockResponse('<html></html>')], $none];
        yield 'no post' => [[new MockResponse('[]')], $none];
        yield 'a file of another site' => [
            [new MockResponse(json_encode([
                self::post(3, '2026-12-17', '<a href="https://other.example/wp-content/uploads/a.xls">schedule</a>'),
            ]))],
            $none,
        ];
    }

    private static function posts(): MockResponse
    {
        return new MockResponse(json_encode([
            self::post(3, '2026-12-18', '<p>Happy holidays</p>'),
            self::post(2, '2026-12-17', '<p><a href="' . self::FILE . '">' . self::FILE . '</a></p>'),
            self::post(1, '2026-12-10', '<p><a href="' . str_replace('1217', '1210', self::FILE) . '">it</a></p>'),
        ]));
    }

    /** @return array<string, mixed> */
    private static function post(int $id, string $day, string $content): array
    {
        return [
            'id' => $id,
            'date' => "{$day}T12:40:00",
            'modified' => "{$day}T12:50:00",
            'content' => ['rendered' => $content],
        ];
    }

    private static function sheet(): string
    {
        return ScheduleFile::with([
            [52, ScheduleFile::day('2026-12-24'), 'Moon', null, 'Example Film', null, null],
        ]);
    }
}
