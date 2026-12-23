<?php

declare(strict_types=1);

use App\Tests\Application\AddFeedContext;
use App\Tests\Application\AnimeContext;
use App\Tests\Application\AskFetchContext;
use App\Tests\Application\ChangeSourceContext;
use App\Tests\Application\ChooseReleaseNameContext;
use App\Tests\Application\DeleteFeedContext;
use App\Tests\Application\FetchAnimeContext;
use App\Tests\Application\FetchCinemaScheduleContext;
use App\Tests\Application\FetchImdbContext;
use App\Tests\Application\FetchMoviesContext;
use App\Tests\Application\FetchMyAnimeListContext;
use App\Tests\Application\FetchSourceContext;
use App\Tests\Application\FetchSteamContext;
use App\Tests\Application\FetchTakeoutContext;
use App\Tests\Application\FetchTeletalMenusContext;
use App\Tests\Application\FindDueSourcesContext;
use App\Tests\Application\ListUnmatchedAnimeContext;
use App\Tests\Application\ListUpcomingAnimeContext;
use App\Tests\Application\ListWaitedMoviesContext;
use App\Tests\Application\MangaContext;
use App\Tests\Application\MoviesContext;
use App\Tests\Application\ShowTeletalDishContext;
use App\Tests\Application\SourcesContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), in the business's
// words, run through the use cases on the application's own container with the in-memory adapters
// (TestContainer, made anew for each scenario). Behat gives each context, and each step, the
// services they name by type (`autowire`). Every context is listed here: the shared ones first,
// then one per use case. The ways in are tested with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            SourcesContext::class,
            AnimeContext::class,
            MoviesContext::class,
            MangaContext::class,
            AddFeedContext::class,
            FetchSourceContext::class,
            ChangeSourceContext::class,
            DeleteFeedContext::class,
            FindDueSourcesContext::class,
            FetchCinemaScheduleContext::class,
            FetchImdbContext::class,
            FetchMyAnimeListContext::class,
            FetchSteamContext::class,
            FetchTakeoutContext::class,
            FetchTeletalMenusContext::class,
            ShowTeletalDishContext::class,
            AskFetchContext::class,
            FetchAnimeContext::class,
            FetchMoviesContext::class,
            ChooseReleaseNameContext::class,
            ListUpcomingAnimeContext::class,
            ListUnmatchedAnimeContext::class,
            ListWaitedMoviesContext::class,
        ),
    ),
);
