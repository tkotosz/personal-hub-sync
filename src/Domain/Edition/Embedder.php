<?php

declare(strict_types=1);

namespace App\Domain\Edition;

/** Gives texts their meaning. It may not answer: an edition is made without it too. */
interface Embedder
{
    /**
     * @param non-empty-list<string> $texts
     * @return list<Meaning>|null one for each text, in order; null when it did not answer
     */
    public function meanings(array $texts): ?array;
}
