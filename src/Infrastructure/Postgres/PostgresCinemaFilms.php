<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\CinemaFilm;
use App\Domain\CinemaFilms;
use App\Domain\ScheduledFilm;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;

/** The films of the cinema calendar in the service's PostgreSQL database (`migrations/012-hucinema.sql`, `016`). */
final readonly class PostgresCinemaFilms implements CinemaFilms
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        try {
            $query = $this->pdo->prepare('SELECT * FROM cinema_films ORDER BY day, key COLLATE "C"');
            $query->execute();
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            throw new RuntimeException('The films could not be read: ' . $exception->getMessage(), 0, $exception);
        }

        return array_values(array_map(self::film(...), $rows));
    }

    public function replace(array $films): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new RuntimeException('The cinema calendar changes only in the transaction of its fetch');
        }
        try {
            $this->pdo->exec('DELETE FROM cinema_films');
            $insert = $this->pdo->prepare(
                'INSERT INTO cinema_films (key, day, original_title, hungarian_title, genres, distributor, age_rating,'
                . ' imdb_id, listed, opening_told) VALUES (?, ?, ?, ?, CAST(? AS jsonb), ?, ?, ?, ?, ?)',
            );
            foreach ($films as $film) {
                $insert->execute([
                    $film->key,
                    ...self::values($film->film),
                    $film->listed ? 'true' : 'false',
                    $film->openingTold,
                ]);
            }
        } catch (PDOException | JsonException $exception) {
            throw new RuntimeException('The films could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function past(): array
    {
        try {
            $query = $this->pdo->prepare('SELECT * FROM cinema_past_films ORDER BY day, original_title COLLATE "C"');
            $query->execute();
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            throw new RuntimeException('The past films could not be read: ' . $exception->getMessage(), 0, $exception);
        }

        return array_values(array_map(self::scheduled(...), $rows));
    }

    public function replacePast(array $films): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new RuntimeException('The past films change only in the transaction of their fetch');
        }
        try {
            $this->pdo->exec('DELETE FROM cinema_past_films');
            $insert = $this->pdo->prepare(
                'INSERT INTO cinema_past_films (day, original_title, hungarian_title, genres, distributor, age_rating,'
                . ' imdb_id) VALUES (?, ?, ?, CAST(? AS jsonb), ?, ?, ?)',
            );
            foreach ($films as $film) {
                $insert->execute(self::values($film));
            }
        } catch (PDOException | JsonException $exception) {
            throw new RuntimeException('The past films could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @return list<?string> in the order of the columns, from `day` to `imdb_id`
     * @throws JsonException
     */
    private static function values(ScheduledFilm $film): array
    {
        return [
            $film->day,
            $film->originalTitle,
            $film->hungarianTitle,
            json_encode($film->genres),
            $film->distributor,
            $film->ageRating,
            $film->imdbId,
        ];
    }

    private static function film(mixed $row): CinemaFilm
    {
        $row = is_array($row) ? $row : [];
        $key = $row['key'] ?? null;
        $told = $row['opening_told'] ?? null;
        if (!is_string($key) || $key === '') {
            throw new RuntimeException('A stored film is not a film');
        }

        return new CinemaFilm(
            $key,
            self::scheduled($row),
            ($row['listed'] ?? null) === true,
            is_string($told) ? $told : null,
        );
    }

    private static function scheduled(mixed $row): ScheduledFilm
    {
        $row = is_array($row) ? $row : [];
        $text = static fn (string $name): ?string => is_string($row[$name] ?? null) ? $row[$name] : null;
        $title = $text('original_title') ?? '';
        $genres = json_decode($text('genres') ?? '[]', true);
        if ($title === '' || $text('day') === null || !is_array($genres)) {
            throw new RuntimeException('A stored film is not a film');
        }

        return new ScheduledFilm(
            $title,
            $text('hungarian_title'),
            $text('day'),
            array_values(array_filter($genres, is_string(...))),
            $text('distributor') ?? '',
            $text('age_rating'),
            $text('imdb_id'),
        );
    }
}
