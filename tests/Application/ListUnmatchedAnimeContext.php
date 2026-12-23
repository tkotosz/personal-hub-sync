<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListUnmatchedAnime\Data\UnmatchedAnime;
use App\Application\ListUnmatchedAnime\Data\UnmatchedAnimeQuery;
use App\Application\ListUnmatchedAnime\ListUnmatchedAnime;
use App\Domain\Anime;
use App\Tests\Support\Named;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of features/list_unmatched_anime.feature: ListUnmatchedAnime. */
final readonly class ListUnmatchedAnimeContext implements Context
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    #[Then('the anime not found are :titles, with the names :names')]
    public function areNotFound(string $titles, string $names): void
    {
        $unmatched = $this->pipelines->run(ListUnmatchedAnime::class, new UnmatchedAnimeQuery());
        Assert::isInstanceOf($unmatched, UnmatchedAnime::class);
        Assert::same(
            array_map(static fn (Anime $anime): string => $anime->shownTitle(), $unmatched->anime),
            Named::titles($titles),
        );
        Assert::same($unmatched->names, Named::titles($names));
    }
}
