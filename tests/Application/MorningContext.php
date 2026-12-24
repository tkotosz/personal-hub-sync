<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddFeed\AddFeed;
use App\Application\AddFeed\Data\NewFeed;
use App\Application\ChooseStory\ChooseStory;
use App\Application\ChooseStory\Data\StoryChoice;
use App\Application\ChooseStory\Error\StoryNotFound;
use App\Application\GiveMeaning\Data\MeaningsGiven;
use App\Application\GiveMeaning\Data\MeaningTurn;
use App\Application\GiveMeaning\GiveMeaning;
use App\Application\ListEditionDays\Data\DaysQuery;
use App\Application\ListEditionDays\Data\EditionDays;
use App\Application\ListEditionDays\ListEditionDays;
use App\Application\ListSavedStories\Data\SavedQuery;
use App\Application\ListSavedStories\Data\SavedStories;
use App\Application\ListSavedStories\ListSavedStories;
use App\Application\MakeEdition\Data\EditionTurn;
use App\Application\MakeEdition\Error\NothingDue;
use App\Application\MakeEdition\MakeEdition;
use App\Application\ShowEdition\Data\EditionQuery;
use App\Application\ShowEdition\Error\EditionNotFound;
use App\Application\ShowEdition\ShowEdition;
use App\Domain\Edition\Choice;
use App\Domain\Edition\KeptEdition;
use App\Domain\Edition\MeaningState;
use App\Domain\Edition\Paper;
use App\Domain\Edition\Story;
use App\Domain\Edition\Topic;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;
use App\Domain\Source;
use App\Domain\YouTube;
use App\Infrastructure\InMemory\InMemoryEditions;
use App\Infrastructure\InMemory\InMemoryEmbedder;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the morning edition: MakeEdition, GiveMeaning, ShowEdition, ListEditionDays, ChooseStory, ListSaved. */
final class MorningContext implements Context
{
    private int $written = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryItems $items,
        private readonly InMemoryEmbedder $embedder,
        private readonly InMemoryEditions $editions,
        private readonly TestClock $clock,
        private readonly LastResult $lastResult,
    ) {
        $this->embedder->subjects = ['bridge', 'bakery', 'snow', 'island', 'lamp'];
    }

    #[Given('the owner follows the papers')]
    public function followsThePapers(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $url = "https://{$row['name']}.example/rss";
            Assert::isInstanceOf($this->pipelines->run(
                AddFeed::class,
                new NewFeed($row['name'], $url, ItemLink::Link, 1800, 200, Topic::from($row['topic'])),
            ), Source::class);
        }
    }

    #[Given('at :time the papers wrote')]
    public function thePapersWrote(string $time, TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $paid = ($row['category'] ?? '') === '(x)';
            $this->write($row['paper'], $row['title'] . ($paid ? ' (x)' : ''), $time, $row['category'] ?? '');
        }
    }

    #[Given('at :time the papers wrote :many articles in :paper and :few in :other')]
    public function thePapersWroteMany(string $time, int $many, string $paper, int $few, string $other): void
    {
        foreach ([$paper => $many, $other => $few] as $name => $count) {
            for ($i = 1; $i <= $count; ++$i) {
                $this->write($name, "Article $i of $name", $time, '');
            }
        }
    }

    #[Given('at :time the channels uploaded')]
    public function theChannelsUploaded(string $time, TableNode $table): void
    {
        $youtube = $this->sources->find(YouTube::SOURCE_ID);
        Assert::notNull($youtube);
        $state = [];
        $videos = [];
        foreach ($table->getHash() as $i => $row) {
            $channel = 'channel ' . $row['channel'];
            $state["sub:$channel"] = $row['channel'];
            $videos[] = new IncomingItem(
                "made-up-$i",
                $row['title'],
                null,
                new DateTimeImmutable($time)->modify("+$i minutes"),
                ['channelId' => [$channel], 'channel' => [$row['channel']], 'baseline' => ['no']],
            );
        }
        $this->items->keepNew($youtube, new IncomingItems($videos, $state), new DateTimeImmutable($time));
    }

    #[Given('the articles can\'t be compared')]
    public function theyCannotBeCompared(): void
    {
        $this->embedder->answers = false;
    }

    #[Given('the morning edition was made at :time')]
    #[When('the morning edition is made at :time')]
    public function theEditionIsMadeAt(string $time): void
    {
        $this->moveTo($time);
        do {
            $given = $this->compare();
        } while ($given->state === MeaningState::Coming);
        $this->lastResult->value = $this->pipelines->run(MakeEdition::class, new EditionTurn($given->state));
    }

    #[When('the articles are compared once')]
    public function theArticlesAreComparedOnce(): void
    {
        $this->moveTo('2026-12-20T19:00:00Z');
        $this->lastResult->value = $this->compare();
    }

    #[Then('/^(\d+) articles were compared, and (more|no more) are to come$/')]
    public function articlesWereCompared(int $count, string $more): void
    {
        Assert::eq($this->lastResult->value, new MeaningsGiven(
            $count,
            $more === 'more' ? MeaningState::Coming : MeaningState::Complete,
        ));
    }

    #[Then('the edition of :day has the stories')]
    public function theEditionHas(string $day, TableNode $table): void
    {
        $stories = array_map(static fn (Story $story): array => [
            'section' => $story->headline->section->value,
            'title' => $story->headline->title,
            'also in' => implode(', ', array_map(
                static fn (Paper $paper): string => $paper->source,
                $story->headline->papers,
            )),
        ], $this->edition($day)->stories);
        Assert::same($stories, $table->getHash());
    }

    #[Then('the edition of :day shows :shown of :found stories from :section')]
    public function theEditionShows(string $day, int $shown, int $found, string $section): void
    {
        $edition = $this->edition($day);
        Assert::same($edition->found[$section] ?? 0, $found);
        Assert::count(array_filter(
            $edition->stories,
            static fn (Story $story): bool => $story->headline->section->value === $section,
        ), $shown);
    }

    #[Then('there is no edition of :day')]
    public function thereIsNoEdition(string $day): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(ShowEdition::class, new EditionQuery($day)),
            EditionNotFound::class,
        );
    }

    #[Then('the latest edition is of :day')]
    public function theLatestEditionIs(string $day): void
    {
        Assert::same($this->edition(null)->day, $day);
    }

    #[Then('there are editions of :days')]
    public function thereAreEditions(string $days): void
    {
        $found = $this->pipelines->run(ListEditionDays::class, new DaysQuery());
        Assert::isInstanceOf($found, EditionDays::class);
        Assert::same($found->days, Named::titles($days));
    }

    #[Then('no edition is due')]
    public function noEditionIsDue(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NothingDue::class);
    }

    #[Then('the owner is told of the edition of :day')]
    public function theOwnerIsToldOfTheEdition(string $day): void
    {
        Assert::same($this->editions->told, [$day]);
    }

    #[Then('/^the owner was told of (one|no) edition$/')]
    public function theOwnerWasTold(string $count): void
    {
        Assert::count($this->editions->told, $count === 'one' ? 1 : 0);
    }

    #[Given('the owner has :choice the story :title')]
    public function theOwnerHasChosen(string $choice, string $title): void
    {
        $this->choose($this->story($title)->id, Choice::from($choice));
        Assert::isInstanceOf($this->lastResult->value, Story::class);
    }

    #[When('the owner takes back what was done with the story :title')]
    public function theOwnerTakesBack(string $title): void
    {
        $this->choose($this->story($title)->id, null);
    }

    #[When('the owner saves a story that is in no edition')]
    public function theOwnerSavesAStoryInNoEdition(): void
    {
        $this->choose('01a27107-0000-7000-8000-000000000000', Choice::Saved);
    }

    #[Then('the story is not found')]
    public function theStoryIsNotFound(): void
    {
        Assert::isInstanceOf($this->lastResult->value, StoryNotFound::class);
    }

    #[Then('the saved stories are :titles')]
    public function theSavedStoriesAre(string $titles): void
    {
        Assert::same($this->saved(), Named::titles($titles));
    }

    #[Then('there are no saved stories')]
    public function thereAreNoSavedStories(): void
    {
        Assert::same($this->saved(), []);
    }

    /** @return list<string> */
    private function saved(): array
    {
        $saved = $this->pipelines->run(ListSavedStories::class, new SavedQuery());
        Assert::isInstanceOf($saved, SavedStories::class);

        return array_map(static fn (Story $story): string => $story->headline->title, $saved->stories);
    }

    private function choose(string $id, ?Choice $choice): void
    {
        $this->clock->pass(1);
        $this->lastResult->value = $this->pipelines->run(ChooseStory::class, new StoryChoice($id, $choice));
    }

    private function story(string $title): Story
    {
        foreach ($this->editions->days(10) as $day) {
            foreach ($this->edition($day)->stories as $story) {
                if ($story->headline->title === $title) {
                    return $story;
                }
            }
        }
        throw new LogicException("No edition has the story $title");
    }

    private function edition(?string $day): KeptEdition
    {
        $edition = $this->pipelines->run(ShowEdition::class, new EditionQuery($day));
        Assert::isInstanceOf($edition, KeptEdition::class);

        return $edition;
    }

    private function compare(): MeaningsGiven
    {
        $given = $this->pipelines->run(GiveMeaning::class, new MeaningTurn());
        Assert::isInstanceOf($given, MeaningsGiven::class);

        return $given;
    }

    private function moveTo(string $time): void
    {
        $this->clock->pass(new DateTimeImmutable($time)->getTimestamp() - $this->clock->now()->getTimestamp());
    }

    /** One article, a moment after the one before. */
    private function write(string $paper, string $title, string $time, string $category): void
    {
        $at = new DateTimeImmutable($time)->modify('+' . 10 * $this->written++ . ' milliseconds');
        $this->items->keepNew(Named::source($this->sources, $paper), new IncomingItems([new IncomingItem(
            "$paper $this->written",
            $title,
            "https://$paper.example/$this->written",
            $at,
            $category === '' ? [] : ['category' => [$category]],
        )]), $at);
    }
}
