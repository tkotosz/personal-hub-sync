<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Reads a feed (RSS or Atom) from the web. Whatever goes wrong out there is a problem returned,
 * not thrown: the source's status records it.
 */
interface FeedReader
{
    public function read(FeedUrl $url): IncomingItems|FetchProblem;
}
