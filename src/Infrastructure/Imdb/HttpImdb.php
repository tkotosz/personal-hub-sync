<?php

declare(strict_types=1);

namespace App\Infrastructure\Imdb;

use App\Domain\FetchProblem;
use App\Domain\Imdb;
use App\Domain\ImdbCheck;
use App\Domain\ImdbList;
use Closure;
use DateTimeImmutable;
use Exception;
use JsonException;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\preg_match;

/**
 * The owner's IMDb account through IMDb's website GraphQL API (`plans/imdb-spike-findings.md`),
 * with the cookie of the `imdb` connection granted to sync (kept in memory only, never logged).
 * The change check is one request; an export is started, `YourExports` read until it is `READY`
 * (the pause doubling from 2 seconds to a minute, 10 minutes at most), and its CSV downloaded at
 * once (its URL expires). Give it an HTTP client without a logger: the cookie is in the headers.
 */
final readonly class HttpImdb implements Imdb
{
    private const string API = 'https://api.graphql.imdb.com/';
    private const string PROVIDER = 'imdb';
    /** IMDb's persisted query of the exports list, as its website sends it (valid on 2026-12-16) */
    private const string YOUR_EXPORTS = '5470e249d72b3078b1ec2c2adc0a4a74ecd822e3333d22182fc71fb78588dcb6';
    private const int MAX_WAIT = 600;
    private const int MAX_BYTES = 50_000_000;
    private const string USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0';

    /** @param Closure(int): void $sleep waits that many seconds */
    public function __construct(
        private HttpClientInterface $http,
        private Connections $connections,
        private Closure $sleep,
    ) {
    }

    public function check(): ImdbCheck|FetchProblem
    {
        $answer = $this->graphql('Check', 'query Check {'
            . ' predefinedList(classType: WATCH_LIST) { id lastModifiedDate }'
            . ' userRatings(first: 50, sort: {by: MOST_RECENT, order: DESC}) {'
            . ' total edges { node { title { id } userRating { value date } } } } }');
        if ($answer instanceof FetchProblem) {
            return $answer;
        }
        $list = is_array($answer['predefinedList'] ?? null) ? $answer['predefinedList'] : [];
        $ratings = is_array($answer['userRatings'] ?? null) ? $answer['userRatings'] : [];
        $id = is_string($list['id'] ?? null) ? $list['id'] : '';
        $total = $ratings['total'] ?? null;
        $newest = [];
        foreach (is_array($ratings['edges'] ?? null) ? $ratings['edges'] : [] as $edge) {
            $node = is_array($edge) && is_array($edge['node'] ?? null) ? $edge['node'] : [];
            $title = is_array($node['title'] ?? null) ? $node['title'] : [];
            $rating = is_array($node['userRating'] ?? null) ? $node['userRating'] : [];
            $newest[] = [$title['id'] ?? null, $rating['value'] ?? null, $rating['date'] ?? null];
        }
        if ($id === '' || !is_int($total)) {
            return self::changed('the change check gave no watchlist or no ratings count');
        }

        return new ImdbCheck(
            $id,
            is_string($list['lastModifiedDate'] ?? null) ? $list['lastModifiedDate'] : '',
            $total,
            sha1(json_encode($newest, JSON_THROW_ON_ERROR)),
        );
    }

    public function export(ImdbList $list, ImdbCheck $check): string|FetchProblem
    {
        $started = new SafeDateTimeImmutable();
        $answer = $list === ImdbList::Ratings
            ? $this->graphql(
                'StartRatingsExport',
                'mutation StartRatingsExport { createRatingsExport { status { id } } }',
            )
            : $this->graphql(
                'StartListExport',
                'mutation StartListExport($listId: ID!)'
                . ' { createListExport(input: {listId: $listId}) { status { id } } }',
                ['listId' => $check->watchlistId],
            );
        if ($answer instanceof FetchProblem) {
            return $answer;
        }
        $created = $answer[$list === ImdbList::Ratings ? 'createRatingsExport' : 'createListExport'] ?? null;
        $status = is_array($created) && is_array($created['status'] ?? null)
            ? ($created['status']['id'] ?? null)
            : null;
        if ($status !== 'PROCESSING' && $status !== 'READY') {
            return self::changed("IMDb did not start the $list->value export");
        }
        $waited = 0;
        $pause = 2;
        while ($waited <= self::MAX_WAIT) {
            ($this->sleep)($pause);
            $waited += $pause;
            $pause = min($pause * 2, 60);
            $url = $this->readyExport($list, $started);
            if ($url instanceof FetchProblem) {
                return $url;
            }
            if ($url !== null) {
                return $this->download($url, $list);
            }
        }

        return new FetchProblem(
            "IMDb's $list->value export was not ready after 10 minutes",
            'Nothing, if it passes: the next fetch tries again.',
        );
    }

    public function movies(string $csv): ?array
    {
        return WatchlistCsv::movies($csv);
    }

    /**
     * The newest export of the list started since `$started` (a minute of clock difference
     * allowed): its URL when `READY`, null while it is not.
     */
    private function readyExport(ImdbList $list, DateTimeImmutable $started): string|FetchProblem|null
    {
        $answer = $this->get([
            'operationName' => 'YourExports',
            'variables' => json_encode(['first' => 4, 'locale' => 'en-US'], JSON_THROW_ON_ERROR),
            'extensions' => json_encode(
                ['persistedQuery' => ['sha256Hash' => self::YOUR_EXPORTS, 'version' => 1]],
                JSON_THROW_ON_ERROR,
            ),
        ]);
        if ($answer instanceof FetchProblem) {
            return $answer;
        }
        $exports = is_array($answer['getExports'] ?? null) ? $answer['getExports'] : [];
        foreach (is_array($exports['edges'] ?? null) ? $exports['edges'] : [] as $edge) {
            $node = is_array($edge) && is_array($edge['node'] ?? null) ? $edge['node'] : [];
            if (($node['exportType'] ?? null) !== ($list === ImdbList::Ratings ? 'RATINGS' : 'LIST')) {
                continue;
            }
            if (self::time($node['startedOn'] ?? null) < $started->getTimestamp() - 60) {
                continue;
            }
            $status = is_array($node['status'] ?? null) ? ($node['status']['id'] ?? null) : null;
            $url = $node['resultUrl'] ?? null;

            return $status === 'READY' && is_string($url) && str_starts_with($url, 'https://') ? $url : null;
        }

        return null;
    }

    private function download(string $url, ImdbList $list): string|FetchProblem
    {
        try {
            $response = $this->http->request('GET', $url, [
                'timeout' => 60,
                'headers' => ['User-Agent' => self::USER_AGENT],
            ]);
            if ($response->getStatusCode() !== 200) {
                return self::changed("the $list->value export's download answered HTTP {$response->getStatusCode()}");
            }
            $csv = $response->getContent();
        } catch (ExceptionInterface) {
            // not the exception's message: it may hold the download's signed URL
            return new FetchProblem(
                "IMDb's $list->value export could not be downloaded",
                'Nothing, if it passes: the next fetch tries again.',
            );
        }
        if (strlen($csv) > self::MAX_BYTES || !str_contains(strtok($csv, "\n") ?: '', 'Const')) {
            return self::changed("the $list->value export is no IMDb CSV");
        }

        return $csv;
    }

    /**
     * A GraphQL operation's `data`, or the problem.
     *
     * @param array<string, mixed> $variables
     * @return array<array-key, mixed>|FetchProblem
     */
    private function graphql(string $operation, string $query, array $variables = []): array|FetchProblem
    {
        $headers = $this->headers();
        if ($headers instanceof FetchProblem) {
            return $headers;
        }
        try {
            $response = $this->http->request('POST', self::API, [
                'headers' => $headers,
                'json' => ['query' => $query, 'operationName' => $operation, 'variables' => (object) $variables],
                'timeout' => 30,
            ]);

            return self::data($response->getStatusCode(), $response->getContent(false));
        } catch (ExceptionInterface $exception) {
            return self::down($exception);
        }
    }

    /**
     * @param array<string, string> $query
     * @return array<array-key, mixed>|FetchProblem
     */
    private function get(array $query): array|FetchProblem
    {
        $headers = $this->headers();
        if ($headers instanceof FetchProblem) {
            return $headers;
        }
        try {
            $response = $this->http->request('GET', self::API, [
                'headers' => $headers,
                'query' => $query,
                'timeout' => 30,
            ]);

            return self::data($response->getStatusCode(), $response->getContent(false));
        } catch (ExceptionInterface $exception) {
            return self::down($exception);
        }
    }

    /** @return array<array-key, mixed>|FetchProblem */
    private static function data(int $status, string $body): array|FetchProblem
    {
        if ($status === 401 || $status === 403) {
            return self::refused();
        }
        try {
            $answer = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::changed("IMDb answered HTTP $status without JSON");
        }
        $errors = is_array($answer) && is_array($answer['errors'] ?? null) ? $answer['errors'] : [];
        $first = is_array($errors[0] ?? null) && is_string($errors[0]['message'] ?? null) ? $errors[0]['message'] : '';
        if (preg_match('/unauthori|forbidden|not logged|sign[ -]?in|authenticat/i', $first) === 1) {
            return self::refused();
        }
        $data = is_array($answer) ? ($answer['data'] ?? null) : null;
        if (!is_array($data) || $errors !== []) {
            $what = $first === '' ? 'no data' : mb_substr($first, 0, 160);

            return self::changed("IMDb answered HTTP $status: $what");
        }

        return $data;
    }

    /** @return array<string, string>|FetchProblem */
    private function headers(): array|FetchProblem
    {
        try {
            $cookie = trim($this->connections->credential(self::PROVIDER)->fields['cookie'] ?? '');
        } catch (NoCredential $missing) {
            return new FetchProblem(
                "No IMDb login for sync ($missing->reason)",
                'Paste your imdb.com cookie into the IMDb connection on the Connections screen and grant it to sync.',
                true,
            );
        } catch (ConnectionsUnavailable) {
            return new FetchProblem('connections did not answer', 'Nothing, if it passes: the next fetch tries again.');
        }
        if ($cookie === '') {
            return self::refused();
        }
        $session = preg_match('/(?:^|;\s*)session-id=([^;]+)/', $cookie, $match) === 1 ? ($match[1] ?? '') : '';

        return [
            'Cookie' => $cookie,
            'x-amzn-sessionid' => $session,
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'application/graphql+json, application/json',
            'Accept-Language' => 'en-US,en;q=0.5',
            'x-imdb-client-name' => 'imdb-web-next-localized',
            'x-imdb-user-country' => 'US',
            'x-imdb-user-language' => 'en-US',
        ];
    }

    private static function time(mixed $value): int
    {
        try {
            return is_string($value) ? new SafeDateTimeImmutable($value)->getTimestamp() : 0;
        } catch (Exception) {
            return 0;
        }
    }

    private static function refused(): FetchProblem
    {
        return new FetchProblem(
            'IMDb refused the login: the cookie has expired or was logged out',
            'Log in on imdb.com, copy the cookie again and paste it into the IMDb connection on the Connections'
            . ' screen.',
            true,
        );
    }

    private static function changed(string $what): FetchProblem
    {
        return new FetchProblem(
            "IMDb's website API answered unexpectedly: $what",
            'If it keeps failing, IMDb changed its website: the imdb adapter needs a look.',
        );
    }

    private static function down(ExceptionInterface $exception): FetchProblem
    {
        return new FetchProblem(
            'IMDb did not answer: ' . $exception->getMessage(),
            'Nothing, if it passes: the next fetch tries again.',
        );
    }
}
