<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Allergen;
use App\Domain\TeletalCourse;
use App\Domain\TeletalCourseKind;
use App\Domain\TeletalDetails;
use App\Domain\TeletalDish;
use App\Domain\TeletalDishType;
use App\Domain\TeletalMenu;
use App\Domain\TeletalStore;
use App\Domain\TeletalWeek;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;

/** Teletál's menus and details in the service's PostgreSQL database (`migrations/015-teletal.sql`). */
final readonly class PostgresTeletalStore implements TeletalStore
{
    /** the number of the lock Teletál is asked under */
    private const int LOCK = 7_383_538;

    public function __construct(private PDO $pdo)
    {
    }

    public function menus(): array
    {
        return array_map(self::menuOf(...), $this->rows('SELECT * FROM teletal_menus ORDER BY week COLLATE "C"', []));
    }

    public function menu(TeletalWeek $week): ?TeletalMenu
    {
        $rows = $this->rows('SELECT * FROM teletal_menus WHERE week = ?', [$week->asString()]);

        return $rows === [] ? null : self::menuOf($rows[0]);
    }

    public function keepMenu(TeletalMenu $menu): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new RuntimeException('A menu of Teletál changes only in the transaction of its fetch');
        }
        $this->rows(
            'INSERT INTO teletal_menus (week, version, dishes) VALUES (?, ?, CAST(? AS jsonb))'
            . ' ON CONFLICT (week) DO UPDATE SET version = excluded.version, dishes = excluded.dishes',
            [$menu->week->asString(), $menu->version, self::json($menu->dishes)],
        );
        $this->rows('DELETE FROM teletal_details WHERE week = ?', [$menu->week->asString()]);
    }

    public function dropBefore(TeletalWeek $week): void
    {
        $this->rows('DELETE FROM teletal_menus WHERE week COLLATE "C" < ?', [$week->asString()]);
        $this->rows('DELETE FROM teletal_details WHERE week COLLATE "C" < ?', [$week->asString()]);
    }

    public function details(TeletalWeek $week, int $day, string $code): ?TeletalDetails
    {
        $rows = $this->rows(
            'SELECT courses FROM teletal_details WHERE week = ? AND day = ? AND code = ?',
            [$week->asString(), $day, $code],
        );

        return $rows === [] ? null : new TeletalDetails(array_map(self::course(...), self::list($rows[0], 'courses')));
    }

    public function keepDetails(TeletalWeek $week, int $day, string $code, TeletalDetails $details): void
    {
        $this->rows(
            'INSERT INTO teletal_details (week, day, code, courses) VALUES (?, ?, ?, CAST(? AS jsonb))'
            . ' ON CONFLICT (week, day, code) DO UPDATE SET courses = excluded.courses',
            [$week->asString(), $day, $code, self::json($details->courses)],
        );
    }

    public function oneAtATime(callable $ask): mixed
    {
        $this->pdo->beginTransaction();
        try {
            // held until the transaction ends, also when the connection is lost
            $this->rows('SELECT pg_advisory_xact_lock(?)', [self::LOCK]);
            $answer = $ask();
            $this->pdo->commit();

            return $answer;
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    /**
     * @param list<string|int> $values
     * @return list<array<mixed>>
     */
    private function rows(string $sql, array $values): array
    {
        try {
            $query = $this->pdo->prepare($sql);
            $query->execute($values);

            return array_values(array_filter($query->fetchAll(PDO::FETCH_ASSOC), is_array(...)));
        } catch (PDOException $exception) {
            throw new RuntimeException(
                "Teletál's menus could not be read or saved: " . $exception->getMessage(),
                0,
                $exception,
            );
        }
    }

    /** @param list<object> $values their public properties, an enum as its value */
    private static function json(array $values): string
    {
        try {
            return json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new RuntimeException("Teletál's menu is no JSON: " . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param array<mixed> $row
     * @return list<array<mixed>>
     */
    private static function list(array $row, string $column): array
    {
        $json = $row[$column] ?? null;
        $values = is_string($json) ? json_decode($json, true) : null;

        return is_array($values)
            ? array_values(array_filter($values, is_array(...)))
            : throw new RuntimeException("A stored menu of Teletál has no $column");
    }

    /** @param array<mixed> $row */
    private static function menuOf(array $row): TeletalMenu
    {
        $week = TeletalWeek::parse(self::text($row, 'week'))
            ?? throw new RuntimeException('A stored menu of Teletál has no week');

        return new TeletalMenu($week, self::text($row, 'version'), array_map(
            static fn (array $dish): TeletalDish => new TeletalDish(
                is_int($dish['day'] ?? null) ? $dish['day'] : 0,
                self::text($dish, 'code'),
                self::text($dish, 'name'),
                ($dish['named'] ?? null) === true,
                is_int($dish['price'] ?? null) ? $dish['price'] : 0,
                self::text($dish, 'category'),
                self::text($dish, 'menuName'),
                TeletalDishType::tryFrom(self::text($dish, 'type')),
            ),
            self::list($row, 'dishes'),
        ));
    }

    /** @param array<mixed> $course */
    private static function course(array $course): TeletalCourse
    {
        $allergens = $course['allergens'] ?? null;
        $kcal = $course['kcal'] ?? null;

        return new TeletalCourse(
            self::text($course, 'name'),
            is_int($kcal) || is_float($kcal) ? (float) $kcal : 0.0,
            TeletalCourseKind::tryFrom(self::text($course, 'kind')),
            is_string($course['photo'] ?? null) ? $course['photo'] : null,
            // an allergen stored that is not known any more must not be left out
            is_array($allergens) ? array_map(
                static fn (mixed $name): Allergen => Allergen::from(is_string($name) ? $name : ''),
                array_values($allergens),
            ) : null,
            is_string($course['ingredients'] ?? null) ? $course['ingredients'] : null,
        );
    }

    /** @param array<mixed> $values */
    private static function text(array $values, string $name): string
    {
        return is_string($values[$name] ?? null) ? $values[$name] : '';
    }
}
