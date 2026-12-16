<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\FeedReader;
use App\Domain\FeedUrl;
use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;

/**
 * Feeds in memory: for the application tests, which say what each URL gives (`give()`). A URL
 * nothing was given for answers as a feed that is gone.
 */
final class InMemoryFeeds implements FeedReader
{
    /** @var array<string, IncomingItems|FetchProblem> by URL */
    private array $feeds = [];

    /** @var list<string> the URLs read, in order */
    public array $read = [];

    /** @var list<ItemLink> the field each read took its items' pages from, in order */
    public array $itemLinks = [];

    public function give(string $url, IncomingItems|FetchProblem $outcome): void
    {
        $this->feeds[$url] = $outcome;
    }

    public function read(FeedUrl $url, ItemLink $itemLink): IncomingItems|FetchProblem
    {
        $this->read[] = $url->asString();
        $this->itemLinks[] = $itemLink;

        return $this->feeds[$url->asString()] ?? new FetchProblem(
            'The feed is not at this address any more (HTTP 404)',
            "Find the site's feed URL and change the source's URL.",
        );
    }
}
