<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;

use function Safe\file_get_contents;
use function Safe\strtotime;
use function Safe\tempnam;
use function Safe\unlink;

/** An invented schedule in the distributors' form: an old Excel file with the sheet `Hetek`, two rows of headings, then the rows given. */
final readonly class ScheduleFile
{
    private const array HEADINGS = [
        'week', 'premier', 'Title', 'Hungarian Title', 'Distributor – HUN', 'Genre (imDb)', 'IMDB link', 'Budget',
    ];

    /** Excel's number of a day, as the schedule's day cells hold it. */
    public static function day(string $day): int
    {
        return intdiv(strtotime("$day 00:00:00 UTC"), 86400) + 25569;
    }

    /**
     * @param list<list<string|int|null>> $rows from the column `week` on
     * @param list<string> $headings
     */
    public static function with(array $rows, string $sheet = 'Hetek', array $headings = self::HEADINGS): string
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle($sheet)->fromArray([$headings, [null, null], ...$rows], null, 'A1', true);
        $file = tempnam(sys_get_temp_dir(), 'test');
        try {
            new Xls($book)->save($file);

            return file_get_contents($file);
        } finally {
            unlink($file);
        }
    }

    /** @return list<string> the headings, one of them another */
    public static function headingsWith(int $column, string $heading): array
    {
        return array_values(array_replace(self::HEADINGS, [$column => $heading]));
    }
}
