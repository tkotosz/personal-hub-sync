<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The owner's Steam games, through Steam's Web API with the owner's key and SteamID64 (the
 * connection the owner fills on the Connections screen). Whatever goes wrong is a problem
 * returned, not thrown: a key refused or game details made private is one only the owner can fix.
 */
interface Steam
{
    /**
     * Every game the owner has, each an item whose source id is the game and its version, the
     * minutes played (`app:570@1234`): a game played since is a new item, one unchanged is not.
     * Its fields: `appId`, `name`, `playtimeMinutes`, and `lastPlayed` when Steam knows it.
     */
    public function ownedGames(): IncomingItems|FetchProblem;
}
