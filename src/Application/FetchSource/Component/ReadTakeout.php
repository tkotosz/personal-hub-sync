<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Domain\FetchProblem;
use App\Domain\IncomingExport;
use App\Domain\IncomingExports;
use App\Domain\SavedFile;
use App\Domain\Source;
use App\Domain\Takeouts;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * A Google Takeout brought into the hub's files: once all of it has arrived in Drive, it is moved
 * into a folder of its own in `photos/imports/`, and is one export. What is remembered: when the
 * last export came, and when its folder was made, so that a move which was interrupted, or whose export was not
 * recorded, is found and ended by the next fetch. No export for 70 days is a problem: Google's
 * schedule ends after a year.
 */
final readonly class ReadTakeout
{
    private const int LATE_AFTER_DAYS = 70;

    public function __construct(private Takeouts $takeouts, private ClockInterface $clock)
    {
    }

    public function __invoke(Source $source): IncomingExports|FetchProblem
    {
        $now = $this->clock->now();
        $last = is_string($source->state['madeAt'] ?? null) ? $source->state['madeAt'] : null;
        $waiting = $this->takeouts->waiting();
        if ($waiting instanceof FetchProblem) {
            return $waiting;
        }
        $folder = $this->takeouts->begun($last);
        if ($folder instanceof FetchProblem) {
            return $folder;
        }
        $whole = $waiting !== null && !$waiting->isArriving($now) ? $waiting : null;
        if ($folder === null) {
            if ($whole === null) {
                return $waiting === null ? $this->nothing($source, $now) : new IncomingExports([], $source->state);
            }
            $missing = $whole->missingParts();
            if ($missing !== []) {
                return self::incomplete($missing);
            }
            $folder = $this->takeouts->begin($now->format('Y-m-d'));
            if ($folder instanceof FetchProblem) {
                return $folder;
            }
        }
        $problem = $whole === null ? null : $this->takeouts->move($whole, $folder);
        if ($problem !== null) {
            return $problem;
        }
        $files = $this->takeouts->files($folder);
        if ($files instanceof FetchProblem) {
            return $files;
        }

        return new IncomingExports(
            [new IncomingExport('photos', '', $files, file: new SavedFile($folder->id, $folder->path))],
            ['madeAt' => $folder->madeAt, 'arrivedAt' => $now->getTimestamp()],
        );
    }

    private function nothing(Source $source, DateTimeImmutable $now): IncomingExports|FetchProblem
    {
        $last = $source->state['arrivedAt'] ?? null;
        $days = intdiv($now->getTimestamp() - (is_int($last) ? $last : $source->createdAt->getTimestamp()), 86400);

        return $days >= self::LATE_AFTER_DAYS ? self::late($days) : new IncomingExports([], $source->state);
    }

    private static function late(int $days): FetchProblem
    {
        return new FetchProblem(
            "No Google Takeout came for $days days",
            'Look at takeout.google.com whether the scheduled export of Google Photos has ended (it runs for a year),'
            . ' and set it up again: only Google Photos, delivered to Drive.',
            true,
        );
    }

    /** @param non-empty-list<int> $missing */
    private static function incomplete(array $missing): FetchProblem
    {
        return new FetchProblem(
            'The Google Takeout in Drive is not whole: missing ' . (count($missing) === 1 ? 'part ' : 'parts ')
            . implode(', ', array_slice($missing, 0, 10)) . (count($missing) > 10 ? ', …' : ''),
            'Look into the folder Takeout in Google Drive (and its trash). If the parts are gone, export again and'
            . ' delete the ones left.',
            true,
        );
    }
}
