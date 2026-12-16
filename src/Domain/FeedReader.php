<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Reads a feed (RSS or Atom) from the web, each item's page taken from the field asked for.
 * Whatever goes wrong out there is a problem returned, not thrown: the source's status records it.
 */
interface FeedReader
{
    public function read(FeedUrl $url, ItemLink $itemLink): IncomingItems|FetchProblem;
}
