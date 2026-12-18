<?php

declare(strict_types=1);

namespace App\Infrastructure\Goodreads;

use function Safe\fclose;
use function Safe\fopen;
use function Safe\fwrite;
use function Safe\json_encode;
use function Safe\preg_match;
use function Safe\rewind;

/** Validate before writing any file. Ignore changing Goodreads metadata and private notes. */
final class LibraryCsv
{
    /** @return array{digest:string,rows:int}|null */
    public static function summary(string $csv): ?array
    {
        if (
            !mb_check_encoding($csv, 'UTF-8') || str_contains($csv, "\0")
            || substr_count($csv, '"') % 2 !== 0
        ) {
            return null;
        }
        $file = fopen('php://memory', 'w+');
        try {
            fwrite($file, str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv);
            rewind($file);
            $header = self::row($file);
            $required = ['Book Id', 'Title', 'Author', 'My Rating', 'Exclusive Shelf', 'Date Read', 'Read Count',
                'Date Added'];
            if (
                $header === null || array_diff($required, $header) !== []
                || count(array_unique($header)) !== count($header)
            ) {
                return null;
            }
            $books = [];
            while (($fields = self::row($file)) !== null) {
                if ($fields === ['']) {
                    continue;
                }
                if (count($fields) !== count($header)) {
                    return null;
                }
                $row = array_combine($header, $fields);
                $id = $row['Book Id'];
                if (
                    preg_match('/^[1-9][0-9]*$/D', $id) !== 1 || isset($books[$id])
                    || $row['Title'] === '' || $row['Exclusive Shelf'] === ''
                    || preg_match('/^([0-5](\.0+)?)?$/D', $row['My Rating']) !== 1
                    || preg_match('/^([0-9]+(\.0+)?)?$/D', $row['Read Count']) !== 1
                    || (int) $row['Read Count'] > 1000
                    || !self::validDate($row['Date Read']) || !self::validDate($row['Date Added'])
                ) {
                    return null;
                }
                $books[$id] = [strtolower($row['Exclusive Shelf']), (int) $row['My Rating'],
                    $row['Date Read'], (int) $row['Read Count']];
            }
            ksort($books, SORT_STRING);
            return ['digest' => hash('sha256', 'library-v1:' . json_encode($books)), 'rows' => count($books)];
        } finally {
            fclose($file);
        }
    }

    /**
     * @param resource $file
     * @return list<string>|null
     */
    private static function row($file): ?array
    {
        // @phpstan-ignore theCodingMachineSafe.function (false means end of file)
        $row = fgetcsv($file, null, ',', '"', '');
        return $row === false ? null : array_map(static fn (?string $v): string => trim((string) $v), $row);
    }

    public static function validDate(string $date): bool
    {
        return $date === '' || (preg_match('#^([0-9]{4})/([0-9]{2})/([0-9]{2})$#D', $date, $parts) === 1
            && isset($parts[1], $parts[2], $parts[3])
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]));
    }
}
