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
    /**
     * The list's entries changed at or after `$since` (all of them when null), the most recently
     * changed first: each an item whose source id is the entry and its version
     * (`anime:52991@2026-12-16T10:00:00+00:00`), its fields the entry as it is now, `updatedAt`
     * among them.
     */
    public function changed(MyAnimeListList $list, ?string $since): IncomingItems|FetchProblem;
}
