<?php

declare(strict_types=1);

namespace App\Infrastructure\Feeds;

use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\NCore;
use DOMDocument;
use DOMElement;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\preg_match;

/** nCore's RSS has no guid and its download link contains the passkey. Never use that link as a fallback. */
final readonly class HttpNCore implements NCore
{
    public function __construct(private HttpClientInterface $http, private Connections $connections)
    {
    }

    public function latest(): IncomingItems|FetchProblem
    {
        try {
            $key = trim($this->connections->credential('ncore')->fields['passkey'] ?? '');
        } catch (NoCredential) {
            return self::refused();
        } catch (ConnectionsUnavailable) {
            return new FetchProblem('Connections did not answer', 'The next fetch tries again.');
        }
        if ($key === '' || str_contains($key, '://')) {
            return self::refused();
        }

        try {
            $response = $this->http->request('GET', 'https://ncore.pro/rss.php', [
                'query' => ['key' => $key],
                'max_redirects' => 0,
                'timeout' => 20,
                'max_duration' => 30,
                'buffer' => false,
            ]);
            $status = $response->getStatusCode();
            if ($status === 401 || $status === 403 || ($status >= 300 && $status < 400)) {
                return self::refused();
            }
            if ($status !== 200) {
                return new FetchProblem("nCore answered HTTP $status", 'The next fetch tries again.');
            }
            $body = '';
            foreach ($this->http->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (strlen($body) > HttpFeedReader::MAX_BYTES) {
                    $response->cancel();

                    return new FetchProblem('The nCore feed exceeds 5 MB', 'Check the nCore feed format.');
                }
            }
        } catch (ExceptionInterface) {
            // HTTP errors may carry the full URL.
            return new FetchProblem('nCore did not answer', 'The next fetch tries again.');
        }

        return self::releases($body, $key);
    }

    private static function refused(): FetchProblem
    {
        return new FetchProblem(
            'No usable nCore feed',
            'Check the RSS passkey in Connections and grant the nCore connection to sync.',
            true,
        );
    }

    private static function releases(string $body, string $key): IncomingItems|FetchProblem
    {
        $xml = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (
                trim($body) === '' || !$xml->loadXML($body, LIBXML_NONET | LIBXML_COMPACT)
                || $xml->documentElement?->localName !== 'rss'
            ) {
                return self::refused();
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $items = [];
        $entries = $xml->getElementsByTagName('item');
        if ($entries->length === 0) {
            return self::refused();
        }
        foreach ($entries as $entry) {
            $category = trim($entry->getElementsByTagName('category')->item(0)->textContent ?? '');
            if (preg_match('/^(Film|Sorozat)(?:\s|$)/u', $category) !== 1) {
                continue;
            }
            $title = trim($entry->getElementsByTagName('title')->item(0)->textContent ?? '');
            $page = self::details($entry);
            if (
                $page === null || $title === '' || str_contains($title, $key) || str_contains($category, $key)
                || str_contains($page, $key)
            ) {
                return new FetchProblem('Invalid nCore release', 'Check the title, category and details page format.');
            }
            $items[$page] = new IncomingItem(
                $page,
                mb_substr($title, 0, 500),
                $page,
                FeedParser::time($entry->getElementsByTagName('pubDate')->item(0)?->textContent),
                ['category' => [mb_substr($category, 0, 200)]],
            );
            if (count($items) === FeedParser::MAX_ITEMS) {
                break;
            }
        }

        return new IncomingItems(array_values($items));
    }

    /**
     * Rebuild from the numeric id alone. Discard any extra parameters and fragments.
     *
     * @return non-empty-string|null
     */
    private static function details(DOMElement $item): ?string
    {
        $comments = $item->getElementsByTagName('comments')->item(0)?->textContent;
        $source = $item->getElementsByTagName('source')->item(0)?->getAttribute('url');
        foreach ([$comments, $source] as $url) {
            if (
                preg_match(
                    '~^(?:https?://(?:www\.)?ncore\.pro)?/torrents\.php\?action=details&id=([0-9]+)(?:[&#]|$)~i',
                    trim($url ?? ''),
                    $match,
                ) === 1 && isset($match[1])
            ) {
                return 'https://ncore.pro/torrents.php?action=details&id=' . $match[1];
            }
        }

        return null;
    }
}
