<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A source the service follows: its name, what reads it (its kind), whether it is on, how often it
 * is fetched, how many of its items are kept, the feed's URL and which field of its items is their
 * page (a feed's), and how fetching goes.
 * `announcing` is false until a fetch works after the source was added or its URL changed: that
 * fetch only fills the store, so a new source does not announce everything its feed holds.
 */
final readonly class Source
{
    /** @param non-empty-string $id a UUIDv7, given by the store */
    public function __construct(
        public string $id,
        public SourceName $name,
        public SourceKind $kind,
        public bool $enabled,
        public FetchInterval $interval,
        public KeepCount $keep,
        public ?FeedUrl $feedUrl,
        public ItemLink $itemLink,
        public bool $announcing,
        public DateTimeImmutable $createdAt,
        public SourceStatus $status = new SourceStatus(),
    ) {
    }

    /** Whether it is time to fetch it: on, and never fetched or fetched an interval ago. */
    public function isDueAt(DateTimeImmutable $now): bool
    {
        $last = $this->status->lastFetchAt;

        return $this->enabled
            && ($last === null || $now->getTimestamp() - $last->getTimestamp() >= $this->interval->seconds());
    }

    /** The source with its settings changed; a new feed URL starts quiet again (see `announcing`). */
    public function withSettings(
        bool $enabled,
        FetchInterval $interval,
        KeepCount $keep,
        ?FeedUrl $feedUrl,
        ItemLink $itemLink,
    ): self {
        $urlChanged = $feedUrl !== null && ($this->feedUrl === null || !$feedUrl->equals($this->feedUrl));

        return new self(
            $this->id,
            $this->name,
            $this->kind,
            $enabled,
            $interval,
            $keep,
            $feedUrl ?? $this->feedUrl,
            $itemLink,
            $urlChanged ? false : $this->announcing,
            $this->createdAt,
            $this->status,
        );
    }

    /** The source after a fetch that worked: from now on, new items are announced. */
    public function fetched(DateTimeImmutable $at): self
    {
        return new self(
            $this->id,
            $this->name,
            $this->kind,
            $this->enabled,
            $this->interval,
            $this->keep,
            $this->feedUrl,
            $this->itemLink,
            true,
            $this->createdAt,
            $this->status->succeeded($at),
        );
    }

    /** The source after a fetch that failed. */
    public function failed(Problem $problem): self
    {
        return new self(
            $this->id,
            $this->name,
            $this->kind,
            $this->enabled,
            $this->interval,
            $this->keep,
            $this->feedUrl,
            $this->itemLink,
            $this->announcing,
            $this->createdAt,
            $this->status->failed($problem),
        );
    }
}
