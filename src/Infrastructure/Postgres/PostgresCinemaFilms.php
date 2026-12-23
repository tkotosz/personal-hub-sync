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

/** The films of the cinema calendar in the service's PostgreSQL database (`migrations/012-hucinema.sql`). */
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
                    $film->film->day,
                    $film->film->originalTitle,
                    $film->film->hungarianTitle,
                    json_encode($film->film->genres),
                    $film->film->distributor,
                    $film->film->ageRating,
                    $film->film->imdbId,
                    $film->listed ? 'true' : 'false',
                    $film->openingTold,
                ]);
            }
        } catch (PDOException | JsonException $exception) {
            throw new RuntimeException('The films could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    private static function film(mixed $row): CinemaFilm
    {
        $row = is_array($row) ? $row : [];
        $text = static fn (string $name): ?string => is_string($row[$name] ?? null) ? $row[$name] : null;
        $key = $text('key') ?? '';
        $title = $text('original_title') ?? '';
        $genres = json_decode($text('genres') ?? '[]', true);
        if ($key === '' || $title === '' || $text('day') === null || !is_array($genres)) {
            throw new RuntimeException('A stored film is not a film');
        }

        return new CinemaFilm(
            $key,
            new ScheduledFilm(
                $title,
                $text('hungarian_title'),
                $text('day'),
                array_values(array_filter($genres, is_string(...))),
                $text('distributor') ?? '',
                $text('age_rating'),
                $text('imdb_id'),
            ),
            ($row['listed'] ?? null) === true,
            $text('opening_told'),
        );
    }
}
