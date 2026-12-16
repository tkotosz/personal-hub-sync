<?php

declare(strict_types=1);

namespace App\Application\ChangeSource\Component;

use App\Application\ChangeSource\Data\CheckedChanges;
use App\Domain\Source;
use App\Domain\SourceNotFound;
use App\Domain\Sources;

/**
 * The source found and its settings changed and saved. A smaller keep count takes effect at the
 * next fetch, when the items the source still lists are known (`Items::keepNew()`). The store can
 * be down: that throws.
 */
final readonly class ApplyChanges
{
    public function __construct(private Sources $sources)
    {
    }

    public function __invoke(CheckedChanges $changes): Source|SourceNotFound
    {
        $source = $this->sources->find($changes->id);
        if ($source === null) {
            return new SourceNotFound($changes->id);
        }
        $changed = $source->withSettings(
            $changes->enabled ?? $source->enabled,
            $changes->interval ?? $source->interval,
            $changes->keep ?? $source->keep,
            $changes->feedUrl,
            $changes->itemLink ?? $source->itemLink,
        );
        $this->sources->save($changed);

        return $changed;
    }
}
