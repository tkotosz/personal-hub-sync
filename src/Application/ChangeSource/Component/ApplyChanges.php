<?php

declare(strict_types=1);

namespace App\Application\ChangeSource\Component;

use App\Application\ChangeSource\Data\CheckedChanges;
use App\Domain\NotAFeed;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceNotFound;
use App\Domain\Sources;

/**
 * The source found and its settings changed and saved (a feed URL, item link and topic only a feed's). A
 * smaller keep count takes effect at the
 * next fetch, when the items the source still lists are known (`Items::keepNew()`). The store can
 * be down: that throws.
 */
final readonly class ApplyChanges
{
    public function __construct(private Sources $sources)
    {
    }

    public function __invoke(CheckedChanges $changes): Source|SourceNotFound|NotAFeed
    {
        $source = $this->sources->find($changes->id);
        if ($source === null) {
            return new SourceNotFound($changes->id);
        }
        $ofFeeds = [$changes->feedUrl, $changes->itemLink, $changes->topic];
        if ($source->kind !== SourceKind::Feed && $ofFeeds !== [null, null, null]) {
            return new NotAFeed($source->name);
        }
        $changed = $source->withSettings(
            $changes->enabled ?? $source->enabled,
            $changes->interval ?? $source->interval,
            $changes->keep ?? $source->keep,
            $changes->feedUrl,
            $changes->itemLink ?? $source->itemLink,
            $changes->topic ?? $source->topic,
        );
        $this->sources->save($changed);

        return $changed;
    }
}
