<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ChooseStory\ChooseStory;
use App\Application\ChooseStory\Data\StoryChoice;
use App\Application\ChooseStory\Error\StoryNotFound;
use App\Application\ListEditionDays\Data\EditionDays;
use App\Application\ListEditionDays\ListEditionDays;
use App\Application\ListSavedStories\Data\SavedStories;
use App\Application\ListSavedStories\ListSavedStories;
use App\Application\ShowEdition\Data\EditionQuery;
use App\Application\ShowEdition\Error\EditionNotFound;
use App\Application\ShowEdition\ShowEdition;
use App\Domain\Edition\Choice;
use App\Domain\Edition\Headline;
use App\Domain\Edition\KeptEdition;
use App\Domain\Edition\Paper;
use App\Domain\Edition\Section;
use App\Domain\Edition\Story;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** A port test: the admin subgraph's fields about the morning editions, stand-ins in place of the use cases. */
final class MorningEditionsTest extends TestCase
{
    private const string ID = '01a27107-56df-7b9b-a174-24084c7e6578';

    public function testAnEditionWithWhatWasLeftOut(): void
    {
        $show = StandIn::giving(new KeptEdition(
            '2026-12-21',
            new DateTimeImmutable('2026-12-21T07:01:00Z'),
            [self::story(null)],
            ['hungary' => 9, 'videos' => 2],
        ));
        $answer = self::send(
            'query($day: String) { syncEdition(day: $day) { day madeAt sections { section found shown }'
            . ' stories { id day section title summary source url publishedAt papers { source title url }'
            . ' choice } } }',
            ['day' => '2026-12-21'],
            [ShowEdition::class => $show],
        );

        self::assertEquals(new EditionQuery('2026-12-21'), $show->received());
        self::assertSame(['data' => ['syncEdition' => [
            'day' => '2026-12-21',
            'madeAt' => '2026-12-21T07:01:00.000Z',
            'sections' => [
                ['section' => 'HUNGARY', 'found' => 9, 'shown' => 1],
                ['section' => 'VIDEOS', 'found' => 2, 'shown' => 0],
            ],
            'stories' => [[
                'id' => self::ID, 'day' => '2026-12-21', 'section' => 'HUNGARY', 'title' => 'Snow',
                'summary' => 'About snow', 'source' => 'north', 'url' => 'https://north.example/1',
                'publishedAt' => '2026-12-20T10:00:00.000Z',
                'papers' => [['source' => 'south', 'title' => 'Snow too', 'url' => 'https://south.example/1']],
                'choice' => null,
            ]],
        ]]], $answer);
    }

    public function testNoEditionIsNullAndNoDayIsRefused(): void
    {
        $show = StandIn::giving(new EditionNotFound(null));
        self::assertSame(
            ['data' => ['syncEdition' => null]],
            self::send('{ syncEdition { day } }', [], [ShowEdition::class => $show]),
        );
        self::assertEquals(new EditionQuery(null), $show->received());

        self::assertArrayHasKey('errors', self::send('{ syncEdition(day: "2026-02-30") { day } }', [], []));
    }

    public function testTheDaysAndTheSavedStories(): void
    {
        self::assertSame(
            ['data' => ['syncEditionDays' => ['2026-12-21'], 'syncSavedStories' => [['choice' => 'SAVED']]]],
            self::send('{ syncEditionDays syncSavedStories { choice } }', [], [
                ListEditionDays::class => StandIn::giving(new EditionDays(['2026-12-21'])),
                ListSavedStories::class => StandIn::giving(new SavedStories([self::story(Choice::Saved)])),
            ]),
        );
    }

    public function testAStoryIsChosenAndTakenBack(): void
    {
        $mutation = 'mutation($input: ChooseSyncStoryInput!)'
            . ' { chooseSyncStory(input: $input) { story { choice } userErrors { path code } } }';
        $choose = StandIn::giving(self::story(Choice::Passed));
        self::assertSame(
            ['data' => ['chooseSyncStory' => ['story' => ['choice' => 'PASSED'], 'userErrors' => []]]],
            self::send(
                $mutation,
                ['input' => ['id' => self::ID, 'choice' => 'PASSED']],
                [ChooseStory::class => $choose],
            ),
        );
        self::assertEquals(new StoryChoice(self::ID, Choice::Passed), $choose->received());

        $gone = StandIn::giving(new StoryNotFound(self::ID));
        self::assertSame(
            ['data' => ['chooseSyncStory' => ['story' => null, 'userErrors' => [
                ['path' => ['input', 'id'], 'code' => 'NOT_FOUND'],
            ]]]],
            self::send($mutation, ['input' => ['id' => self::ID, 'choice' => null]], [ChooseStory::class => $gone]),
        );
        self::assertEquals(new StoryChoice(self::ID, null), $gone->received());
    }

    public function testAStoreThatIsDownIsAnError(): void
    {
        $down = static fn (): StandIn => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'Find'));
        foreach (
            [
                '{ syncEdition { day } }' => ShowEdition::class,
                '{ syncEditionDays }' => ListEditionDays::class,
                '{ syncSavedStories { id } }' => ListSavedStories::class,
                'mutation { chooseSyncStory(input: { id: "1" }) { story { id } } }' => ChooseStory::class,
            ] as $query => $useCase
        ) {
            self::assertArrayHasKey('errors', self::send($query, [], [$useCase => $down()]), $query);
        }
    }

    private static function story(?Choice $choice): Story
    {
        return new Story(self::ID, '2026-12-21', new Headline(
            Section::Hungary,
            'Snow',
            'About snow',
            'north',
            'https://north.example/1',
            new DateTimeImmutable('2026-12-20T10:00:00Z'),
            [new Paper('south', 'Snow too', 'https://south.example/1')],
        ), $choice);
    }

    /**
     * @param array<string, mixed> $variables
     * @param array<class-string, StandIn> $standIns
     * @return array<array-key, mixed>
     */
    private static function send(string $query, array $variables, array $standIns): array
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $answer = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class)(
            Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]),
        );
        $data = Responses::json($answer);
        self::assertIsArray($data);

        return $data;
    }
}
