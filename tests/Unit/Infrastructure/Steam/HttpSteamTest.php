<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Steam;

use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Infrastructure\Steam\HttpSteam;
use App\Tests\Support\TestClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Unit tests of the Steam client on a stand-in HTTP client playing connections and Steam's Web API. */
final class HttpSteamTest extends TestCase
{
    private const string STEAM_ID = '76561190000000001';

    /** @var list<string> the URLs asked for */
    private array $urls = [];

    public function testGamesBecomeVersionedItems(): void
    {
        $read = $this->steam(new MockResponse(json_encode(['response' => ['game_count' => 2, 'games' => [
            ['appid' => 570, 'name' => 'Harbor Lights', 'playtime_forever' => 120, 'rtime_last_played' => 1765875600],
            ['appid' => 620, 'name' => 'Night Crossing', 'playtime_forever' => 0, 'rtime_last_played' => 0],
        ]]])))->ownedGames();

        self::assertInstanceOf(IncomingItems::class, $read);
        self::assertSame(['app:570@120', 'app:620@0'], array_map(static fn ($i) => $i->sourceItemId, $read->items));
        self::assertSame([
            'appId' => ['570'],
            'name' => ['Harbor Lights'],
            'playtimeMinutes' => ['120'],
            'lastPlayed' => ['2025-12-16T09:00:00+00:00'],
        ], $read->items[0]->fields);
        self::assertSame('https://store.steampowered.com/app/570', $read->items[0]->url);
        self::assertArrayNotHasKey('lastPlayed', $read->items[1]->fields);
        $url = $this->urls[1] ?? '';
        self::assertStringStartsWith('https://api.steampowered.com/IPlayerService/GetOwnedGames/v1/?', $url);
        self::assertStringContainsString('steamid=' . self::STEAM_ID, $url);
        self::assertStringContainsString('include_appinfo=true', $url);
    }

    public function testPrivateGameDetailsAreAProblemForTheOwner(): void
    {
        $read = $this->steam(new MockResponse('{"response": {}}'))->ownedGames();

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertTrue($read->ownerMustAct);
        self::assertStringContainsString('private', $read->message);
    }

    public function testARefusedKeyIsAProblemForTheOwner(): void
    {
        $read = $this->steam(new MockResponse('', ['http_code' => 403]))->ownedGames();

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertTrue($read->ownerMustAct);
    }

    public function testASteamIdThatIsNotOneIsAProblemForTheOwner(): void
    {
        $read = $this->steam(new MockResponse('{}'), 'kotosy')->ownedGames();

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertTrue($read->ownerMustAct);
        self::assertCount(1, $this->urls, 'Steam is not asked');
    }

    public function testAServerErrorIsAProblemThatPasses(): void
    {
        $read = $this->steam(new MockResponse('', ['http_code' => 503]))->ownedGames();

        self::assertInstanceOf(FetchProblem::class, $read);
        self::assertFalse($read->ownerMustAct);
    }

    private function steam(MockResponse $steam, string $steamId = self::STEAM_ID): HttpSteam
    {
        $this->urls = [];
        $answer = function (string $method, string $url) use ($steam, $steamId): MockResponse {
            $this->urls[] = $url;

            return str_contains($url, '/connections/steam/credential')
                ? new MockResponse(json_encode([
                    'kind' => 'fields',
                    'fields' => ['key' => 'made-up-key', 'steamid' => $steamId],
                ]))
                : $steam;
        };
        $http = new MockHttpClient($answer);

        return new HttpSteam(
            $http,
            new Connections($http, 'service-token', new TestClock(), 'http://connections:8080'),
        );
    }
}
