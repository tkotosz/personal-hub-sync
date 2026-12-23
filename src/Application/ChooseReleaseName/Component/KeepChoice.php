<?php

declare(strict_types=1);

namespace App\Application\ChooseReleaseName\Component;

use App\Application\ChooseReleaseName\Data\ReleaseNameChoice;
use App\Application\ChooseReleaseName\Error\AnimeNotFound;
use App\Application\ChooseReleaseName\Error\ReleaseNameNotSeen;
use App\Domain\Anime;
use App\Domain\AnimeStore;
use App\Domain\ReleaseName;
use Psr\Clock\ClockInterface;

/** The choice kept. The next fetch of the source `anime` finds the uploads. The store can be down: that throws. */
final readonly class KeepChoice
{
    public function __construct(private AnimeStore $store, private ClockInterface $clock)
    {
    }

    public function __invoke(ReleaseNameChoice $choice): Anime|AnimeNotFound|ReleaseNameNotSeen
    {
        $seen = array_map(static fn (ReleaseName $name): string => $name->name, $this->store->names());
        if (!in_array($choice->name, $seen, true)) {
            return new ReleaseNameNotSeen($choice->name);
        }
        foreach ($this->store->all() as $anime) {
            if ($anime->id === $choice->animeId) {
                $this->store->choose($choice->name, $anime->id, $this->clock->now());

                return $anime;
            }
        }

        return new AnimeNotFound($choice->animeId);
    }
}
