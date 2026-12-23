<?php

declare(strict_types=1);

namespace App\Application\ChooseReleaseName\Data;

/** The owner says that this anime is uploaded under this name. */
final readonly class ReleaseNameChoice
{
    public function __construct(public int $animeId, public string $name)
    {
    }
}
