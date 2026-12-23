<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Domain\FetchProblem;
use App\Domain\Imdb;
use App\Domain\ImdbCheck;
use App\Domain\ImdbList;
use App\Domain\IncomingExport;
use App\Domain\IncomingExports;
use App\Domain\Source;
use App\Domain\WaitedMovie;
use App\Domain\WaitedMovies;
use Psr\Clock\ClockInterface;

/**
 * An IMDb source read: the change check, then an export of what changed (or the weekly ratings
 * export), each downloaded; what the check saw is remembered for the next fetch. Nothing changed:
 * no export, nothing new to remember but the check. The movies of a watchlist exported are kept, for the source
 * `movies`; a file that can't be read leaves them as they are (media, which reads it whole, says what is wrong).
 */
final readonly class ReadImdb
{
    public function __construct(
        private Imdb $imdb,
        private WaitedMovies $movies,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Source $source): IncomingExports|FetchProblem
    {
        $check = $this->imdb->check();
        if ($check instanceof FetchProblem) {
            return $check;
        }
        $now = $this->clock->now();
        $lists = $check->toExport($source->state, $now);
        $exports = [];
        foreach ($lists as $list) {
            $csv = $this->imdb->export($list, $check);
            if ($csv instanceof FetchProblem) {
                return $csv;
            }
            if ($list === ImdbList::Watchlist) {
                $this->keepMovies($this->imdb->movies($csv) ?? $this->movies->all());
            }
            $exports[] = new IncomingExport($list->value, $csv, self::rows($csv));
        }

        return new IncomingExports($exports, $check->remembered($source->state, $lists, $now));
    }

    /** @param list<WaitedMovie> $movies those on the watchlist now */
    private function keepMovies(array $movies): void
    {
        $known = array_column($this->movies->all(), null, 'imdbId');
        $this->movies->replace(array_map(
            static fn (WaitedMovie $movie): WaitedMovie
                => isset($known[$movie->imdbId]) ? $movie->knownAs($known[$movie->imdbId]) : $movie,
            $movies,
        ));
    }

    /** A CSV's rows below its header line (quoted line breaks inside a field are rare in IMDb's exports, and only counted). */
    private static function rows(string $csv): int
    {
        $lines = array_filter(explode("\n", trim($csv)), static fn (string $line): bool => trim($line) !== '');

        return max(0, count($lines) - 1);
    }
}
