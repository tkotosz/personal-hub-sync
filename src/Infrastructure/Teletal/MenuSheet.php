<?php

declare(strict_types=1);

namespace App\Infrastructure\Teletal;

use App\Domain\TeletalDish;
use App\Domain\TeletalDishType;
use App\Domain\TeletalWeek;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

use function Safe\file_put_contents;
use function Safe\preg_match;
use function Safe\preg_replace;
use function Safe\preg_split;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * The dishes of Teletál's weekly spreadsheet (an old Excel file). Its sheet `Étlap` has a line a row (code, category,
 * meal, then the days' names), the sheet `Árak` the prices. A line can be ordered on a day when it has a price for it.
 */
final readonly class MenuSheet
{
    private const string DISHES = 'Étlap';
    private const string PRICES = 'Árak';
    private const array DAYS = [
        'hetfo' => 1, 'kedd' => 2, 'szerda' => 3, 'csutortok' => 4, 'pentek' => 5, 'szombat' => 6, 'vasarnap' => 7,
    ];
    private const string CODE = '/^[A-Z0-9][A-Z0-9-]{0,15}$/D';
    private const string SET_MENUS = 'Menük';
    /** set menus whose category is no name: a shared "Menü", or a sentence about the menu */
    private const array SET_MENU_NAMES = [
        'P' => 'Menü 1',
        'Q' => 'Menü 2',
        'ZR7' => 'Zero menü',
        'SU1' => 'Sulidő 1',
        'SU2' => 'Sulidő 2',
        'Z11' => '8/16 időszakos böjt menü',
        'IR' => 'Inzulinrezisztens menü (85 g CH/nap)',
        'IRN' => 'Inzulinrezisztens menü (160 g CH/nap)',
    ];

    /** @return list<TeletalDish>|string the dishes by day, or why the file can't be read */
    public function dishes(string $xls, TeletalWeek $week): array|string
    {
        try {
            [$dishes, $prices] = self::rows($xls);

            return self::read($dishes, $prices, $week);
        } catch (UnexpectedMenu $unexpected) {
            return $unexpected->getMessage();
        } catch (Throwable) {
            // the reader fails in many ways on a file that is no spreadsheet
            return 'it is no Excel file (.xls)';
        }
    }

    /**
     * @return array{array<int, array<int, string>>, array<int, array<int, string>>} the cells with something in them of
     *     the dishes' and the prices' sheet, by row and column, from 0
     * @throws UnexpectedMenu
     */
    private static function rows(string $xls): array
    {
        $file = tempnam(sys_get_temp_dir(), 'menu');
        try {
            file_put_contents($file, $xls);
            $reader = new Xls();
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly([self::DISHES, self::PRICES]);
            $names = $reader->listWorksheetNames($file);
            foreach ([self::DISHES, self::PRICES] as $name) {
                if (!in_array($name, $names, true)) {
                    throw new UnexpectedMenu("it has no sheet $name");
                }
            }
            $book = $reader->load($file);
            $rows = [
                self::cells($book->getSheetByName(self::DISHES)),
                self::cells($book->getSheetByName(self::PRICES)),
            ];
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }

        return $rows;
    }

    /** @return array<int, array<int, string>> */
    private static function cells(?Worksheet $sheet): array
    {
        $rows = [];
        foreach ($sheet?->getCellCollection()->getCoordinates() ?? [] as $coordinate) {
            $cell = $sheet?->getCell($coordinate);
            // a price is a formula: the result Teletál's Excel stored counts, nothing is calculated here
            $value = $cell?->isFormula() === true ? $cell->getOldCalculatedValue() : $cell?->getValue();
            $text = is_scalar($value) ? (string) $value : '';
            if ($text !== '') {
                [$column, $row] = Coordinate::indexesFromString($coordinate);
                $rows[$row - 1][$column - 1] = str_replace(["\r\n", "\r"], "\n", $text);
            }
        }
        ksort($rows);

        return $rows;
    }

    /**
     * @param array<int, array<int, string>> $rows
     * @param array<int, array<int, string>> $prices
     * @return list<TeletalDish>
     * @throws UnexpectedMenu
     */
    private static function read(array $rows, array $prices, TeletalWeek $week): array
    {
        $title = PlainText::oneLine($rows[0][0] ?? '');
        if (
            preg_match('/^(\d{1,2})\s*\.\s*hét/iu', $title, $number) !== 1
            || (int) ($number[1] ?? 0) !== $week->number
        ) {
            throw new UnexpectedMenu("it is for \"$title\", not for week {$week->number}");
        }
        $nameColumns = self::days($rows[0] ?? []);
        $priceColumns = self::days($prices[0] ?? []);
        if ($nameColumns === [] || $priceColumns === []) {
            throw new UnexpectedMenu('its first row has no days');
        }
        $priceRows = [];
        foreach (array_slice($prices, 1) as $row) {
            $priceRows[self::code($row)] ??= $row;
        }
        $dishes = [];
        $seen = [];
        foreach ($rows as $index => $row) {
            $code = self::code($row);
            $priceRow = $priceRows[$code] ?? null;
            if ($index === 0 || $priceRow === null || isset($seen[$code]) || preg_match(self::CODE, $code) !== 1) {
                continue;
            }
            $seen[$code] = true;
            [$category, $menuName, $type] = self::line($code, $row[1] ?? '');
            foreach ($priceColumns as $day => $priceColumn) {
                $price = is_numeric($priceRow[$priceColumn] ?? null) ? (int) round((float) $priceRow[$priceColumn]) : 0;
                if ($price <= 0) {
                    continue;
                }
                $column = $nameColumns[$day] ?? null;
                $name = $column === null ? '' : self::name($rows, $index, $column, $type === null);
                $dishes[] = new TeletalDish(
                    $day,
                    $code,
                    $name === '' ? $menuName : $name,
                    $name !== '',
                    $price,
                    $category,
                    $menuName,
                    $type,
                );
            }
        }
        if ($dishes === []) {
            throw new UnexpectedMenu('it has no dish with a price');
        }
        // PHP's sort is stable: the lines of a day stay in the file's order
        usort($dishes, static fn (TeletalDish $a, TeletalDish $b): int => $a->day <=> $b->day);

        return $dishes;
    }

    /**
     * The column of each day, from the row that names the days.
     *
     * @param array<int, string> $row
     * @return array<int, int> by day
     */
    private static function days(array $row): array
    {
        $columns = [];
        foreach ($row as $column => $cell) {
            $day = self::DAYS[PlainText::plain(PlainText::oneLine(self::text($cell)))] ?? null;
            if ($day !== null) {
                $columns[$day] ??= $column;
            }
        }
        ksort($columns);

        return $columns;
    }

    /** @param array<int, string> $row */
    private static function code(array $row): string
    {
        return mb_strtoupper(PlainText::oneLine(self::text($row[0] ?? '')));
    }

    /**
     * What the line of a code is, from its category. A set menu's cell also has its weekly price under the name.
     *
     * @return array{string, string, ?TeletalDishType} its category, its menu's name, its type (none: a set menu)
     */
    private static function line(string $code, string $cell): array
    {
        $name = PlainText::oneLine(preg_replace('/\n\s*(5 napra\b.*|\d[\d .]*)\z/su', '', self::text($cell)));
        $plain = PlainText::plain($name);
        $menuName = self::SET_MENU_NAMES[$code] ?? null;
        if ($menuName !== null || preg_match('/menu\b/', $plain) === 1) {
            return [self::SET_MENUS, $menuName ?? $name, null];
        }
        // the vegetarian and vegan lines have no category of their own; the first of them is the soup
        if (preg_match('/^TVE?\d/', $code) === 1) {
            return [
                'Vega & vegán',
                'Vega & vegán',
                $code === 'TVE1' ? TeletalDishType::Soup : TeletalDishType::Main,
            ];
        }
        $name = $name === '' ? 'Egyéb' : $name;

        return [$name, $name, match (1) {
            preg_match('/leves/', $plain) => TeletalDishType::Soup,
            preg_match('/pekaru|zabkasa|reggeli/', $plain) => TeletalDishType::Breakfast,
            preg_match('/hidegkonyha/', $plain) => TeletalDishType::Cold,
            preg_match('/savanyusag/', $plain) => TeletalDishType::Pickle,
            preg_match('/kenyer|cipo/', $plain) => TeletalDishType::Bread,
            preg_match('/desszert|sutemeny/', $plain) => TeletalDishType::Dessert,
            preg_match('/\bital/', $plain) => TeletalDishType::Drink,
            default => TeletalDishType::Main,
        }];
    }

    /**
     * The name of the dish in a column: of a set menu, its courses joined with " / ". The full-day and the 8/16 menu
     * have a row for each meal, the later ones without a code. The insulin-resistance menus have every meal in their
     * first cell, in tags, and the rows below repeat them; there a single line break is inside a dish, and a blank
     * line comes between two.
     *
     * @param array<int, array<int, string>> $rows
     */
    private static function name(array $rows, int $index, int $column, bool $isMenu): string
    {
        $cell = $rows[$index][$column] ?? '';
        if (!$isMenu) {
            return PlainText::oneLine(self::text($cell));
        }
        if (stripos($cell, '<ebed>') !== false) {
            return implode(' / ', self::courses(preg_replace('/<[^>]*>/', "\n\n", $cell), '/\n\s*\n/u'));
        }
        $courses = self::courses(self::text($cell), '/\n/');
        for (
            $next = $index + 1;
            isset($rows[$next]) && self::code($rows[$next]) === ''
                && PlainText::oneLine(self::text($rows[$next][2] ?? '')) !== '';
            ++$next
        ) {
            array_push($courses, ...self::courses(self::text($rows[$next][$column] ?? ''), '/\n/'));
        }

        return implode(' / ', $courses);
    }

    /**
     * The dishes a cell of a set menu lists, each but the last ending in a comma.
     *
     * @return list<string>
     */
    private static function courses(string $text, string $separator): array
    {
        $courses = [];
        foreach (preg_split($separator, $text) as $course) {
            $course = preg_replace('/\s*,$/D', '', PlainText::oneLine($course));
            if ($course !== '') {
                $courses[] = $course;
            }
        }

        return $courses;
    }

    /** A cell without the HTML tags some names contain; the line breaks stay. */
    private static function text(string $cell): string
    {
        return preg_replace('/<[^>]*>/', "\n", $cell);
    }
}
