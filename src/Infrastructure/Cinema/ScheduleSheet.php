<?php

declare(strict_types=1);

namespace App\Infrastructure\Cinema;

use App\Domain\ScheduledFilm;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use Safe\DateTimeImmutable as SafeDate;
use Throwable;

use function Safe\file_put_contents;
use function Safe\preg_match;
use function Safe\preg_replace;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * The films of a schedule's spreadsheet (an old Excel file): its sheet `Hetek` has a film a row, the day only at the
 * first film of a day, and rows for years and empty ones between. A title carries more than the title: the age rating
 * ("(16)", "(16E)" while it is expected), "(ART)", and the real day when it is not the row's ("09.02-től!", "10.30-án
 * …", "11.04.-11.18-ig"). Anything not as expected refuses the whole sheet.
 */
final readonly class ScheduleSheet
{
    private const string SHEET = 'Hetek';
    private const array HEADINGS = [
        1 => 'premier',
        2 => 'title',
        3 => 'hungarian title',
        4 => 'distributor – hun',
        5 => 'genre (imdb)',
        6 => 'imdb link',
    ];
    /** genres misspelled in the schedule, as a rule looks for the right ones */
    private const array GENRES = ['Comdey' => 'Comedy', 'Dokumentary' => 'Documentary', 'Romantic' => 'Romance'];
    /** how far a day in a title may be from its row's: farther, it is part of the title */
    private const int DAYS_OFF = 14;

    /** @return list<ScheduledFilm>|string the films, or why the sheet can't be read */
    public function films(string $xls): array|string
    {
        try {
            return self::read(self::rows($xls));
        } catch (UnexpectedSheet $unexpected) {
            return $unexpected->getMessage();
        } catch (Throwable) {
            // the reader fails in many ways on a file that is no spreadsheet
            return 'it is no Excel file (.xls)';
        }
    }

    /**
     * @return array<int, array<int, mixed>> by row and column, from 0
     * @throws UnexpectedSheet
     */
    private static function rows(string $xls): array
    {
        $file = tempnam(sys_get_temp_dir(), 'schedule');
        try {
            file_put_contents($file, $xls);
            $reader = new Xls();
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly([self::SHEET]);
            if (!in_array(self::SHEET, $reader->listWorksheetNames($file), true)) {
                throw new UnexpectedSheet('it has no sheet ' . self::SHEET);
            }
            $book = $reader->load($file);
            $rows = $book->getSheetByName(self::SHEET)?->toArray(null, false, false, false) ?? [];
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }
        $byNumber = [];
        foreach ($rows as $row) {
            $byNumber[] = array_values($row);
        }

        return $byNumber;
    }

    /**
     * @param array<int, array<int, mixed>> $rows
     * @return list<ScheduledFilm>
     * @throws UnexpectedSheet
     */
    private static function read(array $rows): array
    {
        foreach (self::HEADINGS as $column => $heading) {
            $found = self::text($rows[0][$column] ?? null);
            if (mb_strtolower($found) !== $heading) {
                throw new UnexpectedSheet("a heading is \"$found\" in place of \"$heading\"");
            }
        }
        $films = [];
        $day = null;
        foreach (array_slice($rows, 1, null, true) as $number => $row) {
            $day = self::day($row[1] ?? null, $number + 1) ?? $day;
            $title = self::text($row[2] ?? null);
            if ($title === '') {
                continue;
            }
            if ($day === null) {
                throw new UnexpectedSheet('row ' . ($number + 1) . ' has a film before the first day');
            }
            $film = self::film($title, $day, $row);
            if ($film !== null) {
                $films[] = $film;
            }
        }

        return $films;
    }

    /**
     * The day of a cell: Excel counts days from 1899-12-30. A year's row ("2026. év") and an empty cell have none.
     *
     * @throws UnexpectedSheet
     */
    private static function day(mixed $cell, int $row): ?DateTimeImmutable
    {
        if (self::text($cell) === '' || preg_match('/^\d{4}\. év$/u', self::text($cell)) === 1) {
            return null;
        }
        $days = is_int($cell) || is_float($cell) ? (int) $cell : 0;
        $day = new SafeDate('1899-12-30T00:00:00Z')->modify("+$days days");
        if ($day->format('Y') < '2020' || $day->format('Y') > '2050') {
            throw new UnexpectedSheet("row $row has no day: \"" . self::text($cell) . '"');
        }

        return $day;
    }

    /** @param array<int, mixed> $row */
    private static function film(string $title, DateTimeImmutable $day, array $row): ?ScheduledFilm
    {
        [$title, $day] = self::dayInTitle($title, $day);
        $rating = null;
        while (preg_match('/^(.*\S)\s*\((KN|6|12|16|18|X)?(E|ART| – [^()]*)?\)$/us', $title, $match) === 1) {
            $title = $match[1] ?? '';
            $found = $match[2] ?? '';
            $rating = $found === '' ? $rating : $found;
        }
        if ($title === '') {
            return null;
        }
        $genres = [];
        foreach (explode(',', self::text($row[5] ?? null)) as $genre) {
            $genre = trim($genre);
            $genres[] = self::GENRES[$genre] ?? $genre;
        }
        $hungarian = self::text($row[3] ?? null);
        $link = preg_match('~\btt\d{7,}\b~', self::text($row[6] ?? null), $imdb) === 1 ? $imdb[0] ?? null : null;

        return new ScheduledFilm(
            $title,
            $hungarian === '' ? null : $hungarian,
            $day->format('Y-m-d'),
            array_values(array_unique(array_filter($genres, static fn (string $genre): bool => $genre !== ''))),
            self::text($row[4] ?? null),
            $rating,
            $link,
        );
    }

    /**
     * A title without the note on its day, and the day the note gives (the first one, when it gives several).
     *
     * @return array{string, DateTimeImmutable}
     */
    private static function dayInTitle(string $title, DateTimeImmutable $day): array
    {
        if (preg_match('/^(.*\S)\s+(0[1-9]|1[0-2])\.(0[1-9]|[12]\d|3[01])(?!\d).*$/Uus', $title, $note) !== 1) {
            return [$title, $day];
        }
        foreach ([0, 1, -1] as $years) {
            $year = (int) $day->format('Y') + $years;
            $noted = new SafeDate("$year-01-01T00:00:00Z")
                ->setDate($year, (int) ($note[2] ?? 0), (int) ($note[3] ?? 0));
            if (abs($noted->getTimestamp() - $day->getTimestamp()) <= self::DAYS_OFF * 86400) {
                return [rtrim($note[1] ?? '', " -–\u{a0}"), $noted];
            }
        }

        return [$title, $day];
    }

    /** A cell's text, its spaces (also the ones that don't break) made single. */
    private static function text(mixed $cell): string
    {
        return is_scalar($cell) ? trim(preg_replace('/[\s\x{a0}]+/u', ' ', (string) $cell)) : '';
    }
}
