<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The owner's IMDb account, through IMDb's website API with the login the owner pasted on the
 * Connections screen. Whatever goes wrong is a problem returned, not thrown: a login that is
 * missing or refused is one only the owner can fix.
 */
interface Imdb
{
    /** The change check: two small requests. */
    public function check(): ImdbCheck|FetchProblem;

    /**
     * Has IMDb export the list, waits until it is ready (minutes), and downloads it.
     *
     * @return string|FetchProblem the CSV
     */
    public function export(ImdbList $list, ImdbCheck $check): string|FetchProblem;

    /**
     * The movies in a watchlist export: no series, nothing found out about them yet.
     *
     * @return ?list<WaitedMovie> null when the CSV is none of a watchlist
     */
    public function movies(string $csv): ?array;
}
