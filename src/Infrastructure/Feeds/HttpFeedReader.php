<?php

declare(strict_types=1);

namespace App\Infrastructure\Feeds;

use App\Domain\FeedReader;
use App\Domain\FeedUrl;
use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Feeds read over HTTP: a GET with a time limit (20 seconds without an answer, 30 in all) and a
 * size limit (5 MB), then parsed (`FeedParser`). Whatever goes wrong is a problem with what to do
 * about it.
 */
final readonly class HttpFeedReader implements FeedReader
{
    public const int MAX_BYTES = 5_000_000;

    public function __construct(private HttpClientInterface $http, private FeedParser $parser)
    {
    }

    public function read(FeedUrl $url, ItemLink $itemLink): IncomingItems|FetchProblem
    {
        try {
            $response = $this->http->request('GET', $url->asString(), [
                'headers' => [
                    'accept' => 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.9,'
                        . ' */*;q=0.5',
                    'user-agent' => 'personal-hub-sync/1.0 (feed reader)',
                ],
                'timeout' => 20,
                'max_duration' => 30,
                'max_redirects' => 5,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                return self::refused($status);
            }
            $body = '';
            foreach ($this->http->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (strlen($body) > self::MAX_BYTES) {
                    $response->cancel();

                    return new FetchProblem(
                        'The feed is larger than 5 MB',
                        'Check that the URL is a feed (RSS or Atom), not a page or a file.',
                    );
                }
            }
        } catch (ExceptionInterface $exception) {
            return new FetchProblem(
                'The site did not answer: ' . $exception->getMessage(),
                'Nothing, if it passes: the next fetch tries again. If it keeps failing, open the feed URL in a'
                . ' browser.',
            );
        }

        return $this->parser->parse($body, $itemLink) ?? new FetchProblem(
            'The address gave no RSS or Atom feed',
            'Check the feed URL: opened in a browser, it shows XML.',
        );
    }

    private static function refused(int $status): FetchProblem
    {
        return match (true) {
            $status === 404 || $status === 410 => new FetchProblem(
                "The feed is not at this address any more (HTTP $status)",
                "Find the site's feed URL and change the source's URL.",
            ),
            $status === 401 || $status === 403 => new FetchProblem(
                "The site refused the feed reader (HTTP $status)",
                'Open the feed URL in a browser: if it works there, the site blocks readers like this one.',
            ),
            default => new FetchProblem(
                "The site answered HTTP $status",
                'Nothing, if it passes: the next fetch tries again.',
            ),
        };
    }
}
