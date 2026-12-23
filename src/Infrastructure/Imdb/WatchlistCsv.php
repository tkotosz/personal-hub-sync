<?php

declare(strict_types=1);

namespace App\Infrastructure\Imdb;

use App\Domain\WaitedMovie;

use function Safe\fclose;
use function Safe\fopen;
use function Safe\fwrite;
use function Safe\preg_match;
use function Safe\rewind;

/**
 * The movies in IMDb's watchlist export: a CSV with, among others, `Const` (the IMDb number), `Title`,
 * `Original Title`, `Title Type` and `Year`. The owner's description of a title can span lines.
 */
final readonly class WatchlistCsv
{
    private const array REQUIRED = ['Const', 'Title', 'Title Type'];
    private const array MOVIES = ['movie', 'tv movie', 'tv special', 'video', 'short', 'tv short'];

    /** @return ?list<WaitedMovie> null when the file has other columns */
    public static function movies(string $csv): ?array
    {
        $file = fopen('php://memory', 'w+');
        try {
            fwrite($file, str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv);
            rewind($file);
            $columns = array_flip(array_map(trim(...), self::row($file) ?? []));
            if (array_diff_key(array_flip(self::REQUIRED), $columns) !== []) {
                return null;
            }
            $movies = [];
            while (($row = self::row($file)) !== null) {
                $cell = static fn (string $name): string => trim($row[$columns[$name] ?? -1] ?? '');
                $id = $cell('Const');
                if (
                    preg_match('/^tt\d+$/D', $id) !== 1 || $id === '' || $cell('Title') === ''
                    || !in_array(mb_strtolower($cell('Title Type')), self::MOVIES, true)
                ) {
                    continue;
                }
                $movies[$id] = new WaitedMovie(
                    $id,
                    $cell('Title'),
                    $cell('Original Title') === '' ? $cell('Title') : $cell('Original Title'),
                    preg_match('/^\d{4}$/D', $cell('Year')) === 1 ? (int) $cell('Year') : null,
                );
            }

            return array_values($movies);
        } finally {
            fclose($file);
        }
    }

    /**
     * @param resource $file
     * @return ?list<string> null at the end
     */
    private static function row($file): ?array
    {
        // phpcs:ignore -- PHP's own fgetcsv: false is the end of the file, an answer
        $row = \fgetcsv($file, null, ',', '"', ''); // @phpstan-ignore theCodingMachineSafe.function

        return $row === false ? null : array_map(static fn (?string $cell): string => $cell ?? '', $row);
    }
}
