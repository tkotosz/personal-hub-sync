<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\ListTeletalMenus\Data\TeletalMenus;
use App\Application\ListTeletalMenus\Data\TeletalMenusQuery;
use App\Application\ListTeletalMenus\ListTeletalMenus;
use App\Application\Shared\ById;
use App\Domain\FetchProblem;
use App\Domain\Teletal;
use App\Domain\TeletalDish;
use App\Domain\TeletalDishType;
use App\Domain\TeletalMenu;
use App\Domain\TeletalWeek;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemoryTeletal;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of features/fetch_teletal_menus.feature: FetchSource on the source `teletal`, read by ListTeletalMenus. */
final class FetchTeletalMenusContext implements Context
{
    /** how many weeks were told before the fetch the scenario is about */
    private int $before = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryItems $items,
        private readonly InMemoryTeletal $teletal,
        private readonly TestClock $clock,
    ) {
    }

    #[Given('Teletál has published the menu of :week with :dish')]
    public function hasPublished(string $week, string $dish): void
    {
        $of = TeletalWeek::parse($week);
        Assert::notNull($of);
        $this->teletal->published[$week] = new TeletalMenu($of, "\"$dish\"", [
            new TeletalDish(1, 'L1', $dish, true, 1000, 'Soups', 'Soups', TeletalDishType::Soup),
        ]);
    }

    #[Given('Teletál is down')]
    public function isDown(): void
    {
        $this->teletal->problem = new FetchProblem('Teletál did not answer', 'Wait.');
    }

    #[Given('Teletál is up again')]
    public function isUpAgain(): void
    {
        $this->teletal->problem = null;
    }

    #[Given("Teletál's menus were fetched")]
    public function wereFetched(): void
    {
        $this->areFetched();
    }

    #[When("Teletál's menus are fetched")]
    public function areFetched(): void
    {
        $this->before = count($this->items->announced);
        $fetched = $this->pipelines->run(FetchSource::class, new ById(Teletal::SOURCE_ID));
        Assert::isInstanceOf($fetched, Fetched::class);
    }

    #[When("Teletál's menus are fetched the next day")]
    public function areFetchedTheNextDay(): void
    {
        $this->clock->pass(86400);
        $this->areFetched();
    }

    #[Then('the menus are :menus')]
    public function menusAre(string $menus): void
    {
        $kept = $this->pipelines->run(ListTeletalMenus::class, new TeletalMenusQuery());
        Assert::isInstanceOf($kept, TeletalMenus::class);
        Assert::same(implode(', ', array_map(
            static fn (TeletalMenu $menu): string => "{$menu->week->asString()}: {$menu->dishes[0]->name}",
            $kept->menus,
        )), $menus);
    }

    #[Then('the menu of :week is told')]
    public function isTold(string $week): void
    {
        Assert::count($this->items->announced, $this->before + 1);
        $newest = $this->items->page(1, null, 'teletal', null)->items[0] ?? null;
        Assert::same($newest?->sourceItemId, $week);
        Assert::same($newest->title, "Teletál menu $week");
    }

    #[Then('no new menu is told')]
    public function nothingIsTold(): void
    {
        Assert::count($this->items->announced, $this->before);
    }
}
