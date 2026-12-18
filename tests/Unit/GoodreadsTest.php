<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\FetchProblem;
use App\Infrastructure\Goodreads\HttpGoodreads;
use App\Infrastructure\Goodreads\LibraryCsv;
use App\Infrastructure\Goodreads\ShelfSample;
use App\Tests\Support\TestClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GoodreadsTest extends TestCase
{
    public function testDormantSample(): void
    {
        $books = [];
        for ($i = 1; $i <= 10; ++$i) {
            $books[] = ['id' => (string) $i, 'stars' => null, 'shelves' => ['b', 'a'], 'date' => null, 'reads' => 0];
        }
        $first = ShelfSample::from(20, $books, 'all', 'date_updated', 'd');
        self::assertNotNull($first);
        self::assertArrayHasKey(0, $books);
        $books[0]['shelves'] = ['a', 'b'];
        $tie = ShelfSample::from(20, array_reverse($books), 'all', 'date_updated', 'd');
        self::assertNotNull($tie);
        self::assertFalse($tie->changed($first->digest, static fn () => self::fail('Unneeded repeat')));
        foreach ([['stars' => 3], ['reads' => 1], ['date' => '2024/03/15'], ['shelves' => ['read']]] as $edit) {
            $changed = $books;
            $changed[0] = $edit + $books[0];
            $new = ShelfSample::from(20, $changed, 'all', 'date_updated', 'd');
            self::assertNotNull($new);
            self::assertTrue($new->changed($first->digest, static fn () => $new));
            self::assertNull($new->changed($first->digest, static fn () => $first));
        }
        foreach ([19, 21] as $total) {
            self::assertNotSame($first->digest, ShelfSample::from($total, $books, 'all', 'date_updated', 'd')?->digest);
        }
        self::assertNull(ShelfSample::from(20, $books, 'all', 'date_added', 'd'));
        self::assertNull(ShelfSample::from(0, [], 'all', 'date_updated', 'd'));
        self::assertNotNull(ShelfSample::from(0, [], 'all', 'date_updated', 'd', true));
        self::assertNotNull(ShelfSample::from(1, [$books[0]], 'all', 'date_updated', 'd'));
        self::assertNull(ShelfSample::from(2, [$books[0], $books[0]], 'all', 'date_updated', 'd'));
    }

    public function testValidatedContent(): void
    {
        $header = "Book Id,Title,Author,My Rating,Exclusive Shelf,Date Read,Read Count,Date Added,My Review\n";
        $a = "1,A,B,4.0,read,2024/02/29,2,,\"line one,\nsecond\"\n";
        $b = "2,C,D,0,to-read,,0,,\n";
        $result = LibraryCsv::summary($header . $a . $b);
        self::assertNotNull($result);
        self::assertSame(2, $result['rows']);
        self::assertSame($result, LibraryCsv::summary($header . $b . str_replace('second', 'changed', $a)));
        self::assertNotSame($result, LibraryCsv::summary($header . $b . str_replace('4.0', '3', $a)));
        foreach ([$a . $a, str_replace('2024', '2023', $a), str_replace('4.0', '3.5', $a), '1,A'] as $bad) {
            self::assertNull(LibraryCsv::summary($header . $bad));
        }
        self::assertNull(LibraryCsv::summary($header . substr($a, 0, -2)));
        self::assertNull(LibraryCsv::summary('<html>Sign in</html>'));
    }

    public function testFailuresAndStaleDownloads(): void
    {
        foreach ([302, 202, 403, 429, 500] as $status) {
            $client = self::client([new MockResponse('secret', ['http_code' => $status])]);
            $error = $client->open();
            self::assertInstanceOf(FetchProblem::class, $error);
            self::assertStringNotContainsString('secret', $error->message);
        }
        $client = self::client([new MockResponse('', ['response_headers' => ['Content-Type: text/csv']])]);
        self::assertInstanceOf(FetchProblem::class, $client->download(false, static function (): void {
        }));
        $client = self::client(array_map(
            static fn () => new MockResponse('', ['http_code' => 404]),
            range(1, 30),
        ));
        $timeout = $client->download(true, static function (): void {
        });
        self::assertInstanceOf(FetchProblem::class, $timeout);
        self::assertStringContainsString('timed out', $timeout->message);
    }

    /** @param list<MockResponse> $responses */
    private static function client(array $responses): HttpGoodreads
    {
        $credentials = new MockHttpClient(new MockResponse('{"kind":"fields","fields":{"cookie":"a=secret"}}'));
        return new HttpGoodreads(
            new MockHttpClient($responses),
            new Connections($credentials, 'token', new TestClock(), 'http://connections:8080'),
            static function (): void {
            },
        );
    }
}
