<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;

use function Safe\file_get_contents;
use function Safe\tempnam;
use function Safe\unlink;

/** An invented menu in the form of Teletál's: an old Excel file with the sheets `Étlap` (dishes) and `Árak` (prices). */
final readonly class MenuFile
{
    private const array DAYS = ['Hétfő', 'Kedd', 'Szerda', 'Csütörtök', 'Péntek', 'Szombat', 'Vasárnap'];

    /**
     * @param list<list<string>> $lines each a code, a category, a meal, then a dish for Monday, Tuesday, ...
     * @param array<string, list<int|null>> $prices by code, for Monday, Tuesday, ...
     */
    public static function of(int $week, array $lines, array $prices): string
    {
        $dishes = [["$week. hét", '', '']];
        // the file has the dishes of weekdays only, each with an empty column after it
        foreach (array_slice(self::DAYS, 0, 5) as $day) {
            array_push($dishes[0], $day, '');
        }
        foreach ($lines as $line) {
            $row = array_slice($line, 0, 3);
            foreach (array_slice($line, 3) as $dish) {
                array_push($row, $dish, '');
            }
            $dishes[] = $row;
        }
        $priceRows = [['Kód', 'Heti', ...self::DAYS]];
        foreach ($prices as $code => $ofDays) {
            $priceRows[] = [$code, '', ...$ofDays];
        }

        return self::with(['Étlap' => $dishes, 'Megrendelőlap' => [['Név']], 'Árak' => $priceRows]);
    }

    /** @param array<string, list<list<string|int|null>>> $sheets */
    public static function with(array $sheets): string
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        foreach ($sheets as $name => $rows) {
            $sheet = $book->createSheet()->setTitle($name);
            foreach ($rows as $row => $cells) {
                foreach ($cells as $column => $value) {
                    if ($value !== null && $value !== '') {
                        // a price is a formula, as in Teletál's file
                        $sheet->setCellValue(
                            Coordinate::stringFromColumnIndex($column + 1) . ($row + 1),
                            is_int($value) ? "=$value+0" : $value,
                        );
                    }
                }
            }
        }
        $file = tempnam(sys_get_temp_dir(), 'test');
        try {
            new Xls($book)->save($file);

            return file_get_contents($file);
        } finally {
            unlink($file);
        }
    }
}
