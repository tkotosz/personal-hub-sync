<?php

declare(strict_types=1);

namespace App\Infrastructure\Teletal;

use App\Domain\FetchProblem;
use App\Domain\ReadMenus;
use App\Domain\Teletal;
use App\Domain\TeletalDetails;
use App\Domain\TeletalMenu;
use App\Domain\TeletalWeek;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Teletál's website, asked for one thing at a time: a week's spreadsheet, which it doesn't send again while its version
 * (the ETag) is the known one, and its page for one dish. 20 seconds without an answer and 5 MB are the limits.
 */
final readonly class HttpTeletal implements Teletal
{
    private const string SITE = 'https://www.teletal.hu';
    private const int MAX_BYTES = 5_000_000;
    private const string WAIT = 'Nothing, if it passes: the next fetch tries again. If it keeps failing, open'
        . ' www.teletal.hu/etlap in a browser.';

    public function __construct(private HttpClientInterface $http, private MenuSheet $sheet, private DishPage $page)
    {
    }

    public function menus(array $weeks, array $versions): ReadMenus
    {
        $menus = [];
        $problem = null;
        $published = $versions !== [];
        foreach ($weeks as $week) {
            $version = $versions[$week->asString()] ?? '';
            $url = self::SITE . "/etlap_letoltes/Etlap_{$week->year}_{$week->number}_hu.xls";
            $answer = $this->get($url, [], $version === '' ? [] : ['if-none-match' => $version]);
            if ($answer instanceof FetchProblem) {
                // the site is down: the other weeks would only wait for it too
                return new ReadMenus($menus, $answer);
            }
            [$status, $body, $etag] = $answer;
            if ($status === 404) {
                continue; // not published yet
            }
            $published = true;
            if ($status === 304) {
                continue;
            }
            $dishes = $status === 200 ? $this->sheet->dishes($body, $week) : "HTTP $status";
            if (is_string($dishes)) {
                $problem ??= new FetchProblem(
                    "The menu of {$week->asString()} can't be read: $dishes",
                    "Open $url. The last good menu of the week stays until a readable one comes.",
                );
                continue;
            }
            $menus[] = new TeletalMenu($week, $etag, $dishes);
        }

        return new ReadMenus($menus, $published ? $problem : new FetchProblem(
            'Teletál has no menu for this week or the next ones where it used to be',
            'Open www.teletal.hu/etlap: the way the menu is published may have changed.',
        ));
    }

    public function details(TeletalWeek $week, int $day, string $code): TeletalDetails|FetchProblem
    {
        $answer = $this->get(self::SITE . '/ajax/kodinfo', [
            'ev' => $week->year,
            'het' => $week->number,
            'tipus' => 1,
            'nap' => $day,
            'kod' => $code,
        ], ['accept-language' => 'hu-HU,hu;q=0.9', 'x-requested-with' => 'XMLHttpRequest']);
        if ($answer instanceof FetchProblem) {
            return $answer;
        }
        [$status, $body] = $answer;

        return ($status === 200 ? $this->page->details($body) : null) ?? new FetchProblem(
            $status === 200 ? "Teletál's answer is no page of a dish" : "Teletál answered HTTP $status",
            self::WAIT,
        );
    }

    /**
     * @param array<string, string|int> $query
     * @param array<string, string> $headers
     * @return array{int, string, string}|FetchProblem the status, the body and the ETag
     */
    private function get(string $url, array $query, array $headers): array|FetchProblem
    {
        try {
            $response = $this->http->request('GET', $url, [
                'query' => $query,
                'headers' => ['user-agent' => 'personal-hub-sync/1.0 (menu reader)', ...$headers],
                'timeout' => 20,
                'max_duration' => 60,
                'max_redirects' => 0,
                'buffer' => false,
            ]);
            $status = $response->getStatusCode();
            $etag = $response->getHeaders(false)['etag'][0] ?? '';
            if ($status !== 200) {
                $response->cancel();

                return $status < 500
                    ? [$status, '', $etag]
                    : new FetchProblem("Teletál answered HTTP $status", self::WAIT);
            }
            $body = '';
            foreach ($this->http->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (strlen($body) > self::MAX_BYTES) {
                    $response->cancel();

                    return new FetchProblem('An answer of Teletál is larger than 5 MB', self::WAIT);
                }
            }

            return [$status, $body, $etag];
        } catch (ExceptionInterface $exception) {
            return new FetchProblem('Teletál did not answer: ' . $exception->getMessage(), self::WAIT);
        }
    }
}
