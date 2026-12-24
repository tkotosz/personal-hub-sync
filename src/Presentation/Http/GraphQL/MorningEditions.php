<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ChooseStory\ChooseStory;
use App\Application\ChooseStory\Data\StoryChoice;
use App\Application\ChooseStory\Error\StoryNotFound;
use App\Application\ListEditionDays\Data\DaysQuery;
use App\Application\ListEditionDays\ListEditionDays;
use App\Application\ListSavedStories\Data\SavedQuery;
use App\Application\ListSavedStories\ListSavedStories;
use App\Application\ShowEdition\Data\EditionQuery;
use App\Application\ShowEdition\Error\EditionNotFound;
use App\Application\ShowEdition\ShowEdition;
use App\Domain\Edition\Choice;
use App\Domain\Edition\KeptEdition;
use App\Domain\Edition\Paper;
use App\Domain\Edition\Section;
use App\Domain\Edition\Story;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use GraphQL\Error\UserError;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\preg_match;

/** The admin subgraph's fields about the morning editions. */
final readonly class MorningEditions
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @return array<string, Closure> by the field's name in the schema */
    public function resolvers(): array
    {
        return [
            'Query.syncEdition' => fn (mixed $root, array $args): ?array => $this->edition($args['day'] ?? null),
            'Query.syncEditionDays' => fn (): array => $this->days(),
            'Query.syncSavedStories' => fn (): array => $this->saved(),
            'Mutation.chooseSyncStory' => fn (mixed $root, array $args): array => $this->choose($args['input'] ?? null),
        ];
    }

    /** @return array<string, mixed>|null */
    private function edition(mixed $day): ?array
    {
        if ($day !== null && (!is_string($day) || !self::isDay($day))) {
            throw new UserError('Expected a calendar date (YYYY-MM-DD).');
        }
        $edition = $this->pipelines->run(ShowEdition::class, new EditionQuery($day));

        return match (true) {
            $edition instanceof KeptEdition => self::editionFields($edition),
            $edition instanceof EditionNotFound => null,
            $edition instanceof BrokenPipe => throw new RuntimeException(
                'The edition could not be read',
                0,
                $edition->exception,
            ),
        };
    }

    /** @return list<string> */
    private function days(): array
    {
        $days = $this->pipelines->run(ListEditionDays::class, new DaysQuery());

        return $days instanceof BrokenPipe
            ? throw new RuntimeException('The editions could not be read', 0, $days->exception)
            : $days->days;
    }

    /** @return list<array<string, mixed>> */
    private function saved(): array
    {
        $saved = $this->pipelines->run(ListSavedStories::class, new SavedQuery());

        return $saved instanceof BrokenPipe
            ? throw new RuntimeException('The saved stories could not be read', 0, $saved->exception)
            : array_map(self::storyFields(...), $saved->stories);
    }

    /** @return array<string, mixed> */
    private function choose(mixed $input): array
    {
        $id = is_array($input) ? ($input['id'] ?? null) : null;
        $choice = is_array($input) ? ($input['choice'] ?? null) : null;
        $story = $this->pipelines->run(ChooseStory::class, new StoryChoice(
            is_string($id) ? $id : '',
            is_string($choice) ? Choice::from(strtolower($choice)) : null,
        ));

        return match (true) {
            $story instanceof Story => ['story' => self::storyFields($story), 'userErrors' => []],
            $story instanceof StoryNotFound => ['story' => null, 'userErrors' => [[
                'code' => 'NOT_FOUND', 'path' => ['input', 'id'], 'message' => 'There is no such story.',
            ]]],
            $story instanceof BrokenPipe => throw new RuntimeException(
                'The choice could not be kept',
                0,
                $story->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private static function editionFields(KeptEdition $edition): array
    {
        $shown = array_count_values(array_map(
            static fn (Story $story): string => $story->headline->section->value,
            $edition->stories,
        ));
        $sections = [];
        foreach (Section::cases() as $section) {
            if (isset($edition->found[$section->value])) {
                $sections[] = [
                    'section' => strtoupper($section->value),
                    'found' => $edition->found[$section->value],
                    'shown' => $shown[$section->value] ?? 0,
                ];
            }
        }

        return [
            'day' => $edition->day,
            'madeAt' => self::time($edition->madeAt),
            'stories' => array_map(self::storyFields(...), $edition->stories),
            'sections' => $sections,
        ];
    }

    /** @return array<string, mixed> */
    private static function storyFields(Story $story): array
    {
        $headline = $story->headline;

        return [
            'id' => $story->id,
            'day' => $story->day,
            'section' => strtoupper($headline->section->value),
            'title' => $headline->title,
            'summary' => $headline->summary,
            'source' => $headline->source,
            'url' => $headline->url,
            'publishedAt' => $headline->publishedAt === null ? null : self::time($headline->publishedAt),
            'papers' => array_map(static fn (Paper $paper): array => [
                'source' => $paper->source,
                'title' => $paper->title,
                'url' => $paper->url,
            ], $headline->papers),
            'choice' => $story->choice === null ? null : strtoupper($story->choice->value),
        ];
    }

    private static function isDay(string $day): bool
    {
        return preg_match('/^\d{4}-\d\d-\d\d$/D', $day) === 1
            && checkdate((int) substr($day, 5, 2), (int) substr($day, 8), (int) substr($day, 0, 4));
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
