<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\FetchProblem;
use App\Domain\TakeoutFolder;
use App\Domain\Takeouts;
use App\Domain\WaitingTakeout;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/** Google Drive in memory, for the application tests: what waits in `Takeout/`, and the folders made. */
final class InMemoryTakeouts implements Takeouts
{
    /** @var array<string, string> what waits, the names by their ids */
    private array $waiting = [];
    private ?DateTimeImmutable $newest = null;
    /** @var array<string, array{TakeoutFolder, list<string>}> by path: a folder and the names in it */
    private array $folders = [];
    /** how many files can be moved before Drive stops answering; null: all */
    public ?int $movesLeft = null;

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    /** @param list<string> $names */
    public function deliver(array $names): void
    {
        foreach ($names as $name) {
            $this->waiting["id-$name"] = $name;
        }
        $this->newest = $this->clock->now();
    }

    /** @return list<string> */
    public function inFolder(string $path): array
    {
        return $this->folders[$path][1] ?? [];
    }

    /** @return list<string> */
    public function left(): array
    {
        return array_values($this->waiting);
    }

    public function waiting(): ?WaitingTakeout
    {
        return $this->waiting === [] || $this->newest === null
            ? null
            : new WaitingTakeout($this->waiting, $this->newest);
    }

    public function begun(?string $after): ?TakeoutFolder
    {
        $newest = null;
        foreach ($this->folders as [$folder]) {
            if ($after === null || $folder->madeAt > $after) {
                $newest = $folder;
            }
        }

        return $newest;
    }

    public function begin(string $name): TakeoutFolder
    {
        $folder = new TakeoutFolder(
            "folder-$name",
            "photos/imports/$name",
            $this->clock->now()->format('Y-m-d\TH:i:s.v\Z'),
        );
        $this->folders[$folder->path] = [$folder, []];

        return $folder;
    }

    public function move(WaitingTakeout $takeout, TakeoutFolder $to): ?FetchProblem
    {
        foreach ($takeout->files as $id => $name) {
            if ($this->movesLeft !== null && $this->movesLeft-- <= 0) {
                return new FetchProblem('Google Drive did not answer', 'Nothing, if it passes.');
            }
            $this->folders[$to->path] = [$to, [...$this->inFolder($to->path), $name]];
            unset($this->waiting[$id]);
        }

        return null;
    }

    public function files(TakeoutFolder $folder): int
    {
        return count($this->inFolder($folder->path));
    }
}
