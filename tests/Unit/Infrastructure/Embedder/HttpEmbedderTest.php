<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Embedder;

use App\Domain\Edition\Meaning;
use App\Infrastructure\Embedder\HttpEmbedder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_decode;

/** What the embedder is asked and what its answers mean (personal-hub contract/embedder.md). */
final class HttpEmbedderTest extends TestCase
{
    public function testEachTextGetsItsMeaning(): void
    {
        $response = new MockResponse('{"model":"example-1","vectors":[[0.5,1],[-0.25,0]]}');
        $embedder = new HttpEmbedder(new MockHttpClient($response), 'http://embedder.example/');

        self::assertEquals(
            [new Meaning('example-1', [0.5, 1.0]), new Meaning('example-1', [-0.25, 0.0])],
            $embedder->meanings(['Snow', 'Rain']),
        );
        self::assertSame('http://embedder.example/embed', $response->getRequestUrl());
        $body = $response->getRequestOptions()['body'] ?? null;
        self::assertSame(
            ['role' => 'passage', 'texts' => ['Snow', 'Rain']],
            json_decode(is_string($body) ? $body : '', true),
        );
    }

    #[DataProvider('noAnswers')]
    public function testAnythingElseIsNoAnswer(MockResponse $response): void
    {
        $embedder = new HttpEmbedder(new MockHttpClient($response), 'http://embedder.example');

        self::assertNull($embedder->meanings(['Snow']));
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function noAnswers(): iterable
    {
        yield 'it is down' => [new MockResponse('', ['error' => 'refused'])];
        yield 'it is busy' => [new MockResponse('{}', ['http_code' => 503])];
        yield 'no JSON' => [new MockResponse('hello')];
        yield 'fewer vectors than texts' => [new MockResponse('{"model":"example-1","vectors":[]}')];
        yield 'a vector of nothing' => [new MockResponse('{"model":"example-1","vectors":[[]]}')];
    }

    public function testAHubWithoutOneGivesNoAnswer(): void
    {
        self::assertNull(new HttpEmbedder(new MockHttpClient(), null)->meanings(['Snow']));
    }
}
