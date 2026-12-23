<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The owner's public MyAnimeList lists, through MyAnimeList's API with the app's client id and
 * the owner's username (the connection the owner fills on the Connections screen). Whatever goes
 * wrong is a problem returned, not thrown: a client id refused or a list made private is one only
 * the owner can fix.
 */
interface MyAnimeList
{
    public const string SOURCE_ID = '01a28000-0000-7000-8000-000000000002';

    /**
     * The list's entries changed at or after `$since` (all of them when null), the most recently
     * changed first: each an item whose source id is the entry and its version
     * (`anime:52991@2026-12-16T10:00:00+00:00`), its fields the entry as it is now, `updatedAt`
     * among them.
     */
    public function changed(MyAnimeListList $list, ?string $since): IncomingItems|FetchProblem;

    /** @return list<Anime>|FetchProblem the anime the owner has in this place of the list, all of them */
    public function listed(AnimeListStatus $status): array|FetchProblem;

    /** @return list<Manga>|FetchProblem the manga the owner is reading, all of them, with nothing found out yet */
    public function reading(): array|FetchProblem;

    /** @return list<Anime>|FetchProblem the anime that start in the season, none of them marked as adult */
    public function season(AnimeSeason $season): array|FetchProblem;
}
