<?php

declare(strict_types=1);

namespace App\Application\ChooseReleaseName;

use App\Application\ChooseReleaseName\Component\KeepChoice;
use App\Application\ChooseReleaseName\Data\ReleaseNameChoice;
use App\Application\ChooseReleaseName\Error\AnimeNotFound;
use App\Application\ChooseReleaseName\Error\ReleaseNameNotSeen;
use App\Domain\Anime;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner names the uploads of an anime the hub could not find by itself. */
final readonly class ChooseReleaseName
{
    /** @return Pipeline<ReleaseNameChoice, Anime, AnimeNotFound|ReleaseNameNotSeen|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReleaseNameChoice::class, 'Choose release name')->pipe(KeepChoice::class);
    }
}
