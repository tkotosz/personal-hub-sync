<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowTeletalDish\Data\DishQuery;
use App\Application\ShowTeletalDish\ShowTeletalDish;
use App\Domain\FetchProblem;
use App\Domain\TeletalDetails;
use App\Domain\TeletalDishNotFound;
use App\Infrastructure\InMemory\InMemoryTeletal;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of features/show_teletal_dish.feature: ShowTeletalDish. The menus are FetchTeletalMenusContext's. */
final class ShowTeletalDishContext implements Context
{
    private ?object $shown = null;

    public function __construct(private readonly Pipelines $pipelines, private readonly InMemoryTeletal $teletal)
    {
    }

    #[When('somebody looks at the dish :code of day :day in :week')]
    public function looksAt(string $code, int $day, string $week): void
    {
        $this->shown = $this->pipelines->run(ShowTeletalDish::class, new DishQuery($week, $day, $code));
    }

    #[Then('its details are shown')]
    public function detailsAreShown(): void
    {
        Assert::isInstanceOf($this->shown, TeletalDetails::class);
    }

    #[Then('the problem :message is shown')]
    public function problemIsShown(string $message): void
    {
        Assert::isInstanceOf($this->shown, FetchProblem::class);
        Assert::same($this->shown->message, $message);
    }

    #[Then('there is no such dish')]
    public function isNotFound(): void
    {
        Assert::isInstanceOf($this->shown, TeletalDishNotFound::class);
    }

    #[Then('Teletál was asked for :dishes')]
    public function wasAskedFor(string $dishes): void
    {
        Assert::same(implode(', ', $this->teletal->asked), $dishes);
    }
}
