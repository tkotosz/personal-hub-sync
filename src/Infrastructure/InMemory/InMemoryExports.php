<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListExports\ReadModel\ExportPage;
use App\Application\ListExports\ReadModel\ListedExports;
use App\Domain\Export;
use App\Domain\Exports;
use App\Domain\IncomingExport;
use App\Domain\SavedFile;
use App\Domain\Source;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;

/** The exports recorded in memory: for the application tests. The events a real store announces are only listed (`announced`). */
final class InMemoryExports implements Exports, ListedExports
{
    /** @var list<array{string, Export}> the source's id and the export, oldest first */
    private array $exports = [];

    /** @var list<string> the event types the real store would have recorded, with the export's name */
    public array $announced = [];

    public function keep(Source $source, IncomingExport $export, SavedFile $file, DateTimeImmutable $at): Export
    {
        $kept = new Export(Uuid7::at($at), $source->name, $export->name, $file, $export->rows, $at);
        $this->exports[] = [$source->id, $kept];
        if ($source->announcing && $export->changed) {
            $this->announced[] = "sync.export.received $export->name";
        }
        $of = array_values(array_filter($this->exports, static fn (array $e): bool => $e[0] === $source->id));
        $drop = array_map(
            static fn (array $e): string => $e[1]->id,
            array_slice($of, 0, max(0, count($of) - $source->keep->count())),
        );
        $this->exports = array_values(array_filter(
            $this->exports,
            static fn (array $e): bool => !in_array($e[1]->id, $drop, true),
        ));

        return $kept;
    }

    public function page(int $first, ?string $afterId, ?string $source): ExportPage
    {
        $matching = array_values(array_filter(
            array_reverse(array_column($this->exports, 1)),
            static fn (Export $e): bool => $source === null || $e->source->asString() === $source,
        ));
        $page = $afterId === null ? $matching : array_values(array_filter(
            $matching,
            static fn (Export $e): bool => strcmp($e->id, $afterId) < 0,
        ));

        return new ExportPage(array_slice($page, 0, $first), count($page) > $first, count($matching));
    }
}
