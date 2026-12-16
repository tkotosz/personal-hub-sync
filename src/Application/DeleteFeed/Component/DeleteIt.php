<?php

declare(strict_types=1);

namespace App\Application\DeleteFeed\Component;

use App\Domain\NotAFeed;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\Sources;

/** The feed removed, with its items; a coded source (`imdb`) is not deleted. The store can be down: that throws. */
final readonly class DeleteIt
{
    public function __construct(private Sources $sources)
    {
    }

    public function __invoke(Source $source): Source|NotAFeed
    {
        if ($source->kind !== SourceKind::Feed) {
            return new NotAFeed($source->name);
        }
        $this->sources->delete($source);

        return $source;
    }
}
