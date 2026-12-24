<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Edition\Topic;
use DateTimeImmutable;
use DateTimeZone;

/**
 * A source the service follows: its name, what reads it (its kind), whether it is on, how often it
 * is fetched, how many of its items or exports are kept, the feed's URL and which field of its
 * items is their page (a feed's), and how fetching goes. `announcing` is false until a fetch
 * works after the source was added or its URL changed: that fetch only fills the store, so a new
 * source does not announce everything it holds. `state` is what its adapter remembers between
 * fetches (`imdb`: what the last change check saw); `fetchAsked` a fetch asked for, which the
 * schedule makes at its next look. `topic` is what a feed writes about: its place in the morning
 * edition.
 */
final readonly class Source
{
    /**
     * @param non-empty-string $id a UUIDv7, given by the store
     * @param array<string, string|int> $state
     */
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
        public array $state = [],
        public bool $fetchAsked = false,
        public Topic $topic = Topic::None,
    ) {
    }

    /** Whether it is time to fetch it: asked for, or on and never fetched or fetched an interval ago. */
    public function isDueAt(DateTimeImmutable $now): bool
    {
        $last = $this->status->lastFetchAt;

        if ($this->kind === SourceKind::YouTube) {
            return $this->fetchAsked || (($this->enabled || isset($this->state['identity']))
                && $now->getTimestamp() >= ($this->state['next'] ?? 0));
        }

        if ($this->kind === SourceKind::Goodreads && !$this->fetchAsked) {
            $zone = new DateTimeZone('Europe/Budapest');
            $success = $this->status->lastSuccessAt;
            if (
                !$this->enabled
                || $success?->setTimezone($zone)->format('Y-m') === $now->setTimezone($zone)->format('Y-m')
            ) {
                return false;
            }
            // Pause on an ambiguous generation or login challenge until the owner uses Fetch now.
            return $this->status->failingSince === null || (
                $this->status->lastProblem?->ownerMustAct !== true
                && ($last === null || $now->getTimestamp() - $last->getTimestamp() >= 86400)
            );
        }

        return $this->fetchAsked || ($this->enabled
            && ($last === null || $now->getTimestamp() - $last->getTimestamp() >= $this->interval->seconds()));
    }

    /** The source with its settings changed; a new feed URL starts quiet again (see `announcing`). */
    public function withSettings(
        bool $enabled,
        FetchInterval $interval,
        KeepCount $keep,
        ?FeedUrl $feedUrl,
        ItemLink $itemLink,
        ?Topic $topic = null,
    ): self {
        $urlChanged = $feedUrl !== null && ($this->feedUrl === null || !$feedUrl->equals($this->feedUrl));

        return $this->copy(
            enabled: $enabled,
            interval: $interval,
            keep: $keep,
            feedUrl: $feedUrl ?? $this->feedUrl,
            itemLink: $itemLink,
            topic: $topic,
            announcing: $urlChanged ? false : $this->announcing,
        );
    }

    /** The source after a fetch that worked: from now on, new items are announced. */
    public function fetched(DateTimeImmutable $at): self
    {
        return $this->copy(
            announcing: $this->kind !== SourceKind::Tmdb,
            status: $this->status->succeeded($at),
            fetchAsked: false,
        );
    }

    /** The source after a fetch that failed. */
    public function failed(Problem $problem): self
    {
        return $this->copy(status: $this->status->failed($problem), fetchAsked: false);
    }

    /** The source with a fetch asked for: the schedule makes it at its next look, on or off. */
    public function askedToFetch(): self
    {
        return $this->copy(fetchAsked: true);
    }

    /** @param array<string, string|int> $state what its adapter remembers now */
    public function remembering(array $state): self
    {
        return $this->copy(state: $state);
    }

    /** The source after the owner was told of its failing. */
    public function noticeSent(DateTimeImmutable $at): self
    {
        return $this->copy(status: $this->status->noticeSent($at));
    }

    /** @param array<string, string|int>|null $state */
    private function copy(
        ?bool $enabled = null,
        ?FetchInterval $interval = null,
        ?KeepCount $keep = null,
        ?FeedUrl $feedUrl = null,
        ?ItemLink $itemLink = null,
        ?bool $announcing = null,
        ?SourceStatus $status = null,
        ?array $state = null,
        ?bool $fetchAsked = null,
        ?Topic $topic = null,
    ): self {
        return new self(
            $this->id,
            $this->name,
            $this->kind,
            $enabled ?? $this->enabled,
            $interval ?? $this->interval,
            $keep ?? $this->keep,
            $feedUrl ?? $this->feedUrl,
            $itemLink ?? $this->itemLink,
            $announcing ?? $this->announcing,
            $this->createdAt,
            $status ?? $this->status,
            $state ?? $this->state,
            $fetchAsked ?? $this->fetchAsked,
            $topic ?? $this->topic,
        );
    }
}
