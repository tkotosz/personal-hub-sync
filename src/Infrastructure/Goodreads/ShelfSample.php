<?php

declare(strict_types=1);

namespace App\Infrastructure\Goodreads;

use Closure;

use function Safe\json_encode;

/** Offline only until reading All without changing saved preferences is verified. */
final readonly class ShelfSample
{
    private function __construct(public string $digest)
    {
    }

    /**
     * @param list<array{id:string,stars:?int,shelves:list<string>,date:?string,reads:int}> $books
     */
    public static function from(
        int $total,
        array $books,
        string $shelf,
        string $sort,
        string $order,
        bool $explicitEmpty = false,
    ): ?self {
        if (
            $shelf !== 'all' || $sort !== 'date_updated' || $order !== 'd'
            || count($books) !== min($total, 10) || ($total === 0 && !$explicitEmpty)
        ) {
            return null;
        }
        $rows = [];
        foreach ($books as $book) {
            $id = $book['id'];
            $date = $book['date'];
            $shelves = $book['shelves'];
            if (
                !ctype_digit($id) || isset($rows[$id]) || $book['reads'] < 0
                || ($book['stars'] !== null && ($book['stars'] < 1 || $book['stars'] > 5))
                || ($date !== null && ($date === '' || !LibraryCsv::validDate($date)))
                || $shelves === [] || in_array('', $shelves, true)
            ) {
                return null;
            }
            sort($shelves, SORT_STRING);
            $rows[$id] = [$book['stars'], $shelves, $date, $book['reads']];
        }
        ksort($rows, SORT_STRING);
        return new self(hash('sha256', 'sample-v1:' . json_encode([$total, $rows])));
    }

    /**
     * Null means unstable. Only checkpoint a confirmed change after committing its export.
     * @param Closure(): ?self $repeat
     */
    public function changed(string $checkpoint, Closure $repeat): ?bool
    {
        if ($checkpoint === $this->digest) {
            return false;
        }
        return $repeat()?->digest === $this->digest ? true : null;
    }
}
