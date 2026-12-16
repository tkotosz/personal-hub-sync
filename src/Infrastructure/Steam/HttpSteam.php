<?php

declare(strict_types=1);

namespace App\Infrastructure\Steam;

use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Steam;
use DateTimeZone;
use JsonException;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Safe\DateTimeImmutable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\preg_match;

/**
 * The owner's Steam games through Steam's Web API (`IPlayerService/GetOwnedGames`, with the names
 * and the free games played), with the key and SteamID64 of the `steam` connection granted to sync
 * (kept in memory only). The key travels in the URL's query: give it an HTTP client without a
 * logger, and never log a URL of it.
 */
final readonly class HttpSteam implements Steam
{
    private const string API = 'https://api.steampowered.com/IPlayerService/GetOwnedGames/v1/';
    private const string PROVIDER = 'steam';

    public function __construct(private HttpClientInterface $http, private Connections $connections)
    {
    }

    public function ownedGames(): IncomingItems|FetchProblem
    {
        try {
            $fields = $this->connections->credential(self::PROVIDER)->fields;
        } catch (NoCredential $missing) {
            return new FetchProblem(
                "No Steam connection for sync ($missing->reason)",
                'Fill the Steam connection (your Steam Web API key and your SteamID64) on the Connections screen and'
                . ' grant it to sync.',
                true,
            );
        } catch (ConnectionsUnavailable) {
            return new FetchProblem('connections did not answer', 'Nothing, if it passes: the next fetch tries again.');
        }
        $key = trim($fields['key'] ?? '');
        $steamId = trim($fields['steamid'] ?? '');
        if ($key === '' || preg_match('/^\d{17}$/', $steamId) !== 1) {
            return self::refused('the connection lacks the key, or the SteamID64 is not 17 digits');
        }
        try {
            $response = $this->http->request('GET', self::API, [
                'query' => [
                    'key' => $key,
                    'steamid' => $steamId,
                    'include_appinfo' => 'true',
                    'include_played_free_games' => 'true',
                    'format' => 'json',
                ],
                'timeout' => 30,
            ]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (ExceptionInterface) {
            // not the exception's message: it holds the URL, and the key is in it
            return new FetchProblem('Steam did not answer', 'Nothing, if it passes: the next fetch tries again.');
        }
        if ($status === 401 || $status === 403) {
            return self::refused("Steam answered HTTP $status (the key refused)");
        }
        if ($status !== 200) {
            return new FetchProblem(
                "Steam answered HTTP $status",
                'Nothing, if it passes: the next fetch tries again.',
            );
        }
        try {
            $answer = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return new FetchProblem(
                'Steam answered no JSON',
                'If it keeps failing, Steam changed its API: the steam adapter needs a look.',
            );
        }
        $response = is_array($answer) && is_array($answer['response'] ?? null) ? $answer['response'] : null;
        $games = is_array($response) && is_array($response['games'] ?? null) ? $response['games'] : null;
        if ($games === null) {
            // Steam answers an empty `response` when the profile's game details are not visible
            return self::refused('Steam gave no games: the profile\'s game details may be private');
        }
        $items = [];
        foreach ($games as $game) {
            $item = is_array($game) ? self::item($game) : null;
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return new IncomingItems($items);
    }

    /** @param array<array-key, mixed> $game */
    private static function item(array $game): ?IncomingItem
    {
        $appId = $game['appid'] ?? null;
        $minutes = $game['playtime_forever'] ?? 0;
        if (!is_int($appId) || !is_int($minutes)) {
            return null;
        }
        $name = is_string($game['name'] ?? null) ? $game['name'] : "Steam app $appId";
        $lastPlayed = $game['rtime_last_played'] ?? 0;
        $played = is_int($lastPlayed) && $lastPlayed > 0
            ? new DateTimeImmutable("@$lastPlayed")->setTimezone(new DateTimeZone('UTC'))
            : null;
        $fields = [
            'appId' => [(string) $appId],
            'name' => [$name],
            'playtimeMinutes' => [(string) $minutes],
        ];
        if ($played !== null) {
            $fields['lastPlayed'] = [$played->format(DATE_ATOM)];
        }

        return new IncomingItem(
            "app:$appId@$minutes",
            $name,
            "https://store.steampowered.com/app/$appId",
            $played,
            $fields,
        );
    }

    private static function refused(string $why): FetchProblem
    {
        return new FetchProblem(
            "Steam refused: $why",
            'Check the Steam connection (key, SteamID64) on the Connections screen, and that your Steam profile\'s'
            . ' game details are public.',
            true,
        );
    }
}
