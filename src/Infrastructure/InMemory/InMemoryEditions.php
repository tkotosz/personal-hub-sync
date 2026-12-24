<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Edition\Choice;
use App\Domain\Edition\Edition;
use App\Domain\Edition\Editions;
use App\Domain\Edition\Headline;
use App\Domain\Edition\KeptEdition;
use App\Domain\Edition\Story;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;

/** The editions in memory: for the application tests (`told`: the days the owner was told of). */
final class InMemoryEditions implements Editions
{
    /** @var array<string, KeptEdition> by day */
    private array $editions = [];
    /** @var array<string, DateTimeImmutable> by story */
    private array $chosenAt = [];

    /** @var list<string> */
    public array $told = [];

    public function has(string $day): bool
    {
        return isset($this->editions[$day]);
    }

    public function keep(Edition $edition, bool $tell): void
    {
        if ($this->has($edition->day)) {
            return;
        }
        $this->editions[$edition->day] = new KeptEdition($edition->day, $edition->madeAt, array_map(
            static fn (Headline $one): Story => new Story(Uuid7::at($edition->madeAt), $edition->day, $one),
            $edition->headlines,
        ), $edition->found);
        if ($tell) {
            $this->told[] = $edition->day;
        }
    }

    public function find(?string $day): ?KeptEdition
    {
        $day ??= $this->days(1)[0] ?? '';

        return $this->editions[$day] ?? null;
    }

    public function days(int $most): array
    {
        $days = array_keys($this->editions);
        rsort($days);

        return array_slice($days, 0, $most);
    }

    public function saved(): array
    {
        $saved = array_values(array_filter(
            $this->stories(),
            static fn (Story $story): bool => $story->choice === Choice::Saved,
        ));
        usort($saved, fn (Story $a, Story $b): int => $this->chosenAt[$b->id] <=> $this->chosenAt[$a->id]);

        return $saved;
    }

    public function choose(string $storyId, ?Choice $choice, DateTimeImmutable $at): ?Story
    {
        $chosen = array_find($this->stories(), static fn (Story $story): bool => $story->id === $storyId)
            ?->chosen($choice);
        if ($chosen === null) {
            return null;
        }
        $edition = $this->editions[$chosen->day];
        $this->editions[$chosen->day] = new KeptEdition($edition->day, $edition->madeAt, array_map(
            static fn (Story $story): Story => $story->id === $storyId ? $chosen : $story,
            $edition->stories,
        ), $edition->found);
        $this->chosenAt[$storyId] = $at;

        return $chosen;
    }

    /** @return list<Story> */
    private function stories(): array
    {
        return array_merge(...array_map(
            static fn (KeptEdition $edition): array => $edition->stories,
            array_values($this->editions),
        ));
    }
}
