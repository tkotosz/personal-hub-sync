<?php

declare(strict_types=1);

namespace App\Infrastructure\Goodreads;

use App\Domain\FetchProblem;
use Closure;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\preg_match;

/** No redirects, disk buffering, HTTP logger or response text in errors. */
final class HttpGoodreads
{
    private const string SITE = 'https://www.goodreads.com';
    private const string IMPORT = '/review/import';
    private string $cookie = '';
    private string $path = '';
    private string $token = '';

    /** @param Closure(int): void $sleep */
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly Connections $connections,
        private readonly Closure $sleep,
    ) {
    }

    public function open(): ?FetchProblem
    {
        try {
            $this->cookie = trim($this->connections->credential('goodreads')->fields['cookie'] ?? '');
        } catch (NoCredential) {
            return self::login();
        } catch (ConnectionsUnavailable) {
            return new FetchProblem('Connections unavailable', 'Retry later.');
        }
        if (preg_match('/^[^=; ]+=[ -~]+$/D', $this->cookie) !== 1) {
            return self::login();
        }
        $html = $this->request('GET', self::IMPORT, 'text/html');
        if ($html instanceof FetchProblem) {
            return $html;
        }
        $doc = new DOMDocument();
        if ($html === '' || !@$doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return self::invalid();
        }
        $xpath = new DOMXPath($doc);
        $token = $xpath->evaluate('string(//meta[@name="csrf-token"]/@content)');
        $nodes = $xpath->query('//*[@data-userid]');
        if (!is_string($token) || preg_match('/^[!-~]+$/D', $token) !== 1 || $nodes === false) {
            return self::invalid();
        }
        foreach ($nodes as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            $id = $node->getAttribute('data-userid');
            $button = $node->getAttribute('id') . $node->getAttribute('class')
                . $node->getAttribute('value') . $node->getAttribute('name') . $node->textContent;
            if (ctype_digit($id) && str_contains(strtolower($button), 'export')) {
                $this->token = $token;
                $this->path = '/review_porter/export/' . $id;
                return null;
            }
        }
        return self::login();
    }

    public function start(): ?FetchProblem
    {
        $result = $this->request('POST', $this->path, 'text/plain', [
            'X-CSRF-Token' => $this->token,
            'X-Requested-With' => 'XMLHttpRequest',
            'Origin' => self::SITE,
            'Referer' => self::SITE . self::IMPORT,
        ]);
        return $result instanceof FetchProblem ? $result : null;
    }

    /** @param Closure(): void $sawPending */
    public function download(bool $pending, Closure $sawPending): string|FetchProblem
    {
        $file = $this->path . '/goodreads_export.csv';
        $deadline = microtime(true) + 90;
        for ($i = 0; $i < 30 && microtime(true) < $deadline; ++$i) {
            $head = $this->request('HEAD', $file, 'text/csv');
            if ($head instanceof FetchProblem) {
                return $head;
            }
            if ($head === 'pending') {
                if (!$pending) {
                    $sawPending();
                    $pending = true;
                }
                ($this->sleep)(3);
                continue;
            }
            if (!$pending) {
                return new FetchProblem('Could not confirm a fresh Goodreads export', 'Check Goodreads first.', true);
            }
            return $this->request('GET', $file, 'text/csv');
        }
        return new FetchProblem('Goodreads export timed out', 'Fetch now resumes the pending download.', true);
    }

    /** @param array<string,string> $headers */
    private function request(string $method, string $path, string $type, array $headers = []): string|FetchProblem
    {
        try {
            $response = $this->http->request($method, self::SITE . $path, [
                'headers' => ['Cookie' => $this->cookie, 'Cache-Control' => 'no-cache'] + $headers,
                'max_redirects' => 0,
                'max_duration' => 20,
                'buffer' => false,
            ]);
            $status = $response->getStatusCode();
            if ($status === 404 && $method === 'HEAD') {
                return 'pending';
            }
            if ($status === 429) {
                return new FetchProblem('Goodreads rate limit', 'Wait before fetching again.', true);
            }
            if (($status >= 300 && $status < 400) || in_array($status, [202, 401, 403], true)) {
                return self::login();
            }
            $mime = $response->getHeaders(false)['content-type'][0] ?? '';
            if ($status !== 200 || strtolower(trim(explode(';', $mime)[0])) !== $type) {
                return self::invalid();
            }
            $body = '';
            foreach ($this->http->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (strlen($body) > 20 * 1024 * 1024) {
                    $response->cancel();
                    return self::invalid();
                }
            }
            return $body;
        } catch (ExceptionInterface) {
            return new FetchProblem('Goodreads did not respond', 'Check the export page before retrying.', true);
        }
    }

    private static function login(): FetchProblem
    {
        return new FetchProblem(
            'Goodreads sign-in required or challenged',
            'Sign in on Goodreads, replace the Cookie header value in Connections, grant sync and use Fetch now.',
            true,
        );
    }

    public static function invalid(): FetchProblem
    {
        return new FetchProblem('Invalid Goodreads response', 'Check the library export on Goodreads.', true);
    }
}
