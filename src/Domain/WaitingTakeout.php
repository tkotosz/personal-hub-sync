<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

use function Safe\preg_match;

/**
 * An export as Google delivered it: one ZIP file, or numbered parts (`takeout-…-1-002.zip`; a video
 * too large for a ZIP comes by itself, its number at the end of its name: `lake-003.mp4`).
 */
final readonly class WaitingTakeout
{
    /** Google delivers a large export over hours, file by file: it is whole when nothing came for this long. */
    private const int QUIET = 6 * 3600;

    /** @param non-empty-array<string, string> $files the names by their ids in Drive */
    public function __construct(public array $files, public DateTimeImmutable $newest)
    {
    }

    public function isArriving(DateTimeImmutable $now): bool
    {
        return $now->getTimestamp() - $this->newest->getTimestamp() < self::QUIET;
    }

    /** @return list<int> the numbers of the parts left out between the first and the last */
    public function missingParts(): array
    {
        $numbers = [];
        foreach ($this->files as $name) {
            if (preg_match('/-(\d{3,})(\.[^.]+)?$/D', $name, $found) === 1) {
                $numbers[] = (int) ($found[1] ?? 0);
            }
        }

        return $numbers === [] ? [] : array_values(array_diff(range(1, max($numbers)), $numbers));
    }
}
