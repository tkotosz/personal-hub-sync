<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListUpcomingAnime\Data\UpcomingAnime;
use App\Application\ListUpcomingAnime\Data\UpcomingAnimeQuery;
use App\Application\ListUpcomingAnime\ListUpcomingAnime;
use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Tests\Support\Named;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of features/list_upcoming_anime.feature: ListUpcomingAnime. */
final readonly class ListUpcomingAnimeContext implements Context
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    #[Then('the anime from :from to :through are :titles')]
    public function areAll(string $from, string $through, string $titles): void
    {
        $this->check(new UpcomingAnimeQuery($from, $through), $titles);
    }

    #[Then('the planned anime from :from to :through are :titles')]
    public function arePlanned(string $from, string $through, string $titles): void
    {
        $this->check(new UpcomingAnimeQuery($from, $through, AnimeListStatus::Planned), $titles);
    }

    private function check(UpcomingAnimeQuery $query, string $titles): void
    {
        $upcoming = $this->pipelines->run(ListUpcomingAnime::class, $query);
        Assert::isInstanceOf($upcoming, UpcomingAnime::class);
        Assert::same(
            array_map(static fn (Anime $anime): string => $anime->shownTitle(), $upcoming->anime),
            Named::titles($titles),
        );
    }
}
