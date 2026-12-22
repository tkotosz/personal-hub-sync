<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The Google Takeouts Google delivers into the owner's Google Drive, in its folder `Takeout/`,
 * outside the hub's folder. Whatever goes wrong out there is a problem returned, not thrown.
 */
interface Takeouts
{
    public const string SOURCE_ID = '01a28000-0000-7000-8000-000000000009';

    /** What waits in `Takeout/`; null when nothing does. */
    public function waiting(): WaitingTakeout|FetchProblem|null;

    /**
     * The newest folder made by `begin()` after a moment (every one without it): a move that an
     * earlier fetch did not end, or whose export was never recorded. Null when there is none.
     */
    public function begun(?string $after): TakeoutFolder|FetchProblem|null;

    /**
     * A new folder for an export in the hub's `photos/imports/`.
     *
     * @param non-empty-string $name
     */
    public function begin(string $name): TakeoutFolder|FetchProblem;

    /** Moves everything that waits into the folder. Done again after an interruption, it goes on. */
    public function move(WaitingTakeout $takeout, TakeoutFolder $to): ?FetchProblem;

    /** How many files are in the folder. */
    public function files(TakeoutFolder $folder): int|FetchProblem;
}
