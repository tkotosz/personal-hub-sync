<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChooseReleaseName\ChooseReleaseName;
use App\Application\ChooseReleaseName\Data\ReleaseNameChoice;
use App\Application\ChooseReleaseName\Error\ReleaseNameNotSeen;
use App\Domain\AnimeStore;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The step of choosing a name (features/fetch_anime.feature): ChooseReleaseName. */
final readonly class ChooseReleaseNameContext implements Context
{
    public function __construct(
        private Pipelines $pipelines,
        private AnimeStore $store,
        private LastResult $lastResult,
    ) {
    }

    #[When('the owner says that :name is :title')]
    public function ownerSays(string $name, string $title): void
    {
        $id = 0;
        foreach ($this->store->all() as $anime) {
            $id = $anime->shownTitle() === $title ? $anime->id : $id;
        }
        $this->lastResult->value = $this->pipelines->run(ChooseReleaseName::class, new ReleaseNameChoice($id, $name));
    }

    #[Then('the name is refused')]
    public function isRefused(): void
    {
        Assert::isInstanceOf($this->lastResult->value, ReleaseNameNotSeen::class);
    }
}
