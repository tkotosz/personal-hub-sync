<?php

declare(strict_types=1);

namespace App\Infrastructure\Cinema;

use App\Domain\CinemaEdition;
use App\Domain\CinemaSchedule;
use App\Domain\FetchProblem;
use DateTimeZone;
use Exception;
use Safe\DateTimeImmutable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\json_decode;
use function Safe\preg_match;

/**
 * The schedule on filmforgalmazok.hu, a WordPress site: the newest post of its schedule category that links a
 * spreadsheet, and the spreadsheet itself when the post is another one than last time or was changed since. Only
 * files of the site's own uploads are followed. 20 seconds without an answer and 5 MB are the limits.
 */
final readonly class HttpCinemaSchedule implements CinemaSchedule
{
    private const string POSTS = 'https://filmforgalmazok.hu/wp-json/wp/v2/posts';
    private const int CATEGORY = 6;
    private const int MAX_BYTES = 5_000_000;

    public function __construct(private HttpClientInterface $http, private ScheduleSheet $sheet)
    {
    }

    public function latest(?string $known): CinemaEdition|FetchProblem|null
    {
        $posts = $this->get(self::POSTS, [
            'categories' => self::CATEGORY,
            'per_page' => 5,
            '_fields' => 'id,date,modified,content',
        ]);
        if ($posts instanceof FetchProblem) {
            return $posts;
        }
        $post = self::newest($posts);
        if ($post === null) {
            return new FetchProblem(
                'The latest posts on filmforgalmazok.hu link no schedule',
                'Open filmforgalmazok.hu: the way the schedule is published may have changed.',
            );
        }
        [$id, $published, $url] = $post;
        if ($id === $known) {
            return null;
        }
        $file = $this->get($url);
        if ($file instanceof FetchProblem) {
            return $file;
        }
        $films = $this->sheet->films($file);

        return is_string($films)
            ? new FetchProblem(
                "The cinema schedule can't be read: $films",
                "Open $url. The last good calendar stays until a readable one comes.",
            )
            : new CinemaEdition($id, $published, $films);
    }

    /** @return array{string, DateTimeImmutable, string}|null the edition's id, when it was published, its spreadsheet */
    private static function newest(string $json): ?array
    {
        try {
            $posts = json_decode($json, true);
        } catch (Exception) {
            return null;
        }
        foreach (is_array($posts) ? $posts : [] as $post) {
            $post = is_array($post) ? $post : [];
            $content = is_array($post['content'] ?? null) ? $post['content']['rendered'] ?? null : null;
            $id = $post['id'] ?? null;
            $date = $post['date'] ?? null;
            $modified = $post['modified'] ?? null;
            if (
                !is_int($id) || !is_string($date) || !is_string($modified) || !is_string($content)
                || preg_match(
                    '~https://filmforgalmazok\.hu/wp-content/uploads/[A-Za-z0-9/_.-]+\.xlsx?(?=["\'<\s])~',
                    $content,
                    $link,
                ) !== 1 || !isset($link[0])
            ) {
                continue;
            }
            try {
                return ["$id@$modified", new DateTimeImmutable($date, new DateTimeZone('Europe/Budapest')), $link[0]];
            } catch (Exception) {
                continue;
            }
        }

        return null;
    }

    /** @param array<string, string|int> $query */
    private function get(string $url, array $query = []): string|FetchProblem
    {
        try {
            $response = $this->http->request('GET', $url, [
                'query' => $query,
                'headers' => ['user-agent' => 'personal-hub-sync/1.0 (cinema schedule reader)'],
                'timeout' => 20,
                'max_duration' => 60,
                'max_redirects' => 0,
                'buffer' => false,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                return new FetchProblem(
                    "filmforgalmazok.hu answered HTTP $status",
                    'Nothing, if it passes: the next fetch tries again. If it keeps failing, open the site in a'
                    . ' browser.',
                );
            }
            $body = '';
            foreach ($this->http->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (strlen($body) > self::MAX_BYTES) {
                    $response->cancel();

                    return new FetchProblem(
                        'The answer of filmforgalmazok.hu is larger than 5 MB',
                        'Open the latest schedule on filmforgalmazok.hu and look at its size.',
                    );
                }
            }

            return $body;
        } catch (ExceptionInterface $exception) {
            return new FetchProblem(
                'filmforgalmazok.hu did not answer: ' . $exception->getMessage(),
                'Nothing, if it passes: the next fetch tries again.',
            );
        }
    }
}
