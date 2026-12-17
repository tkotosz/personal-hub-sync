<?php

declare(strict_types=1);

namespace App\Infrastructure\Imdb;

use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\inflate_add;
use function Safe\inflate_get_read_len;
use function Safe\inflate_init;
use function Safe\preg_match;

/** IMDb's daily personal-use subset. Never buffer the response or write a catalogue file. */
final readonly class TitleBasics
{
    private const string HEADER = "tconst\ttitleType\tprimaryTitle\toriginalTitle\tisAdult\tstartYear"
        . "\tendYear\truntimeMinutes\tgenres";

    public function __construct(private HttpClientInterface $http)
    {
    }

    /** @return iterable<array{id:string,title:string,original:?string,year:?string,genres:list<string>}> */
    public function movies(): iterable
    {
        $response = $this->http->request('GET', 'https://datasets.imdbws.com/title.basics.tsv.gz', [
            'buffer' => false, 'timeout' => 60, 'max_duration' => 1200, 'headers' => ['Accept-Encoding' => 'identity'],
        ]);
        $size = $response->getHeaders()['content-length'][0] ?? null;
        $gzip = inflate_init(ZLIB_ENCODING_GZIP);
        $bytes = 0;
        $header = true;
        $tail = '';
        foreach ($this->http->stream($response) as $chunk) {
            $data = $chunk->getContent();
            for ($offset = 0; $offset < strlen($data); $offset += 16384) {
                $block = substr($data, $offset, 16384);
                $bytes += strlen($block);
                // zlib warns on a bad checksum. Safe still throws, and the scan reports the failure.
                $text = @inflate_add($gzip, $block);
                if (inflate_get_read_len($gzip) !== $bytes) {
                    throw new RuntimeException('Invalid IMDb gzip stream');
                }
                $lines = explode("\n", $tail . $text);
                $tail = array_pop($lines);
                if (strlen($tail) > 65536) {
                    throw new RuntimeException('Oversized IMDb row');
                }
                foreach ($lines as $line) {
                    if ($header) {
                        if ($line !== self::HEADER) {
                            throw new RuntimeException('Unexpected IMDb header');
                        }
                        $header = false;
                        continue;
                    }
                    if (substr_count($line, "\t") !== 8) {
                        throw new RuntimeException('Malformed IMDb row');
                    }
                    if (!str_contains($line, "\tmovie\t")) {
                        continue;
                    }
                    [$id, $type, $title, $original, $adult, $year,,, $genres] = explode("\t", $line);
                    if ($type !== 'movie' || $adult !== '0') {
                        continue;
                    }
                    if (
                        preg_match('/^tt[0-9]+$/D', $id) !== 1
                        || ($year !== '\N' && preg_match('/^[0-9]{4}$/D', $year) !== 1)
                    ) {
                        throw new RuntimeException('Invalid IMDb identifier or year');
                    }
                    $tags = $genres === '\N' ? [] : array_unique(array_map(trim(...), explode(',', $genres)));
                    sort($tags);
                    yield [
                        'id' => $id,
                        'title' => $title === '\N' ? $id : $title,
                        'original' => $original === '\N' ? null : $original,
                        'year' => $year === '\N' ? null : $year,
                        'genres' => $tags,
                    ];
                }
            }
        }
        if (
            $header || $tail !== '' || inflate_get_status($gzip) !== ZLIB_STREAM_END
            || ($size !== null && (int) $size !== $bytes)
        ) {
            throw new RuntimeException('Incomplete IMDb snapshot');
        }
    }
}
