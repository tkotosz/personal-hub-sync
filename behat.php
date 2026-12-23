<?php

declare(strict_types=1);

use App\Tests\Application\AddFeedContext;
use App\Tests\Application\AskFetchContext;
use App\Tests\Application\ChangeSourceContext;
use App\Tests\Application\DeleteFeedContext;
use App\Tests\Application\FetchCinemaScheduleContext;
use App\Tests\Application\FetchImdbContext;
use App\Tests\Application\FetchMyAnimeListContext;
use App\Tests\Application\FetchSourceContext;
use App\Tests\Application\FetchSteamContext;
use App\Tests\Application\FetchTakeoutContext;
use App\Tests\Application\FindDueSourcesContext;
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
            AskFetchContext::class,
        ),
    ),
);
