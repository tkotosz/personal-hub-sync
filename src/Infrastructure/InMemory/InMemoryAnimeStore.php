<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Anime;
use App\Domain\AnimeStore;
use App\Domain\ReleaseName;
use DateTimeImmutable;

/** The anime and the names they are uploaded under in memory, for the application tests. */
final class InMemoryAnimeStore implements AnimeStore
{
    /** @var list<Anime> */
    private array $anime = [];
    /** @var array<string, ReleaseName> */
    private array $names = [];

    public function all(): array
    {
        return $this->anime;
    }

    public function replace(array $anime): void
    {
        usort($anime, static fn (Anime $a, Anime $b): int => $a->id <=> $b->id);
        $this->anime = $anime;
    }

    public function names(): array
    {
        $names = array_values($this->names);
        usort($names, static fn (ReleaseName $a, ReleaseName $b): int => strcmp($a->name, $b->name));

        return $names;
    }

    public function see(array $names, DateTimeImmutable $forgetBefore): void
    {
        foreach ($names as $name) {
            $known = $this->names[$name->name] ?? null;
            $this->names[$name->name] = $known !== null && $known->chosen
                ? new ReleaseName($name->name, $known->animeId, $name->seenAt, true)
                : $name;
        }
        $this->names = array_filter(
            $this->names,
            static fn (ReleaseName $name): bool => $name->chosen || $name->seenAt >= $forgetBefore,
        );
    }

    public function choose(string $name, int $animeId, DateTimeImmutable $at): void
    {
        foreach ($this->names as $key => $old) {
            if ($old->chosen && $old->animeId === $animeId) {
                $this->names[$key] = new ReleaseName($old->name, null, $old->seenAt);
            }
        }
        $this->names[$name] = new ReleaseName($name, $animeId, ($this->names[$name] ?? null)->seenAt ?? $at, true);
    }
}
