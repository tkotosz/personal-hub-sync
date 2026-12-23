<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\FetchProblem;
use App\Domain\Imdb;
use App\Domain\ImdbCheck;
use App\Domain\ImdbList;
use App\Infrastructure\Imdb\WatchlistCsv;

/**
 * The owner's IMDb account in memory: for the application tests, which say what the change check
 * sees (`see()`), what each export holds, or that the login is refused (`refuse()`).
 * `exported` lists the exports made, in order.
 */
final class InMemoryImdb implements Imdb
{
    private ImdbCheck|FetchProblem $check;

    /** @var array<string, string> each list's CSV */
    private array $csv = ['ratings' => "Const,Your Rating\n", 'watchlist' => "Position,Const\n"];

    /** @var list<string> */
    public array $exported = [];

    public function __construct()
    {
        $this->check = new ImdbCheck('ls0000001', '2026-12-01T10:00:00Z', 0, sha1('none'));
    }

    /** @param non-empty-string $ratingsDigest */
    public function see(string $watchlistModifiedAt, int $ratingsTotal, string $ratingsDigest): void
    {
        $this->check = new ImdbCheck('ls0000001', $watchlistModifiedAt, $ratingsTotal, $ratingsDigest);
    }

    public function holds(ImdbList $list, string $csv): void
    {
        $this->csv[$list->value] = $csv;
    }

    public function refuse(): void
    {
        $this->check = new FetchProblem(
            'IMDb refused the login: the cookie has expired or was logged out',
            'Log in on imdb.com, copy the cookie again and paste it into the IMDb connection on the Connections'
            . ' screen.',
            true,
        );
    }

    public function check(): ImdbCheck|FetchProblem
    {
        return $this->check;
    }

    public function export(ImdbList $list, ImdbCheck $check): string
    {
        $this->exported[] = $list->value;

        return $this->csv[$list->value];
    }

    public function movies(string $csv): ?array
    {
        return WatchlistCsv::movies($csv);
    }
}
