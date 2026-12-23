<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\MovieName;
use App\Domain\WaitedMovie;
use App\Domain\WaitedMovies;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;

/** The movies on the owner's watchlist in the service's PostgreSQL database (`migrations/014-movies.sql`). */
final readonly class PostgresWaitedMovies implements WaitedMovies
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        try {
            $query = $this->pdo->prepare(
                'SELECT imdb_id, title, original_title, year, hungarian_title, names, ' . Times::column('titles_at')
                . ', opens_on, cinema_title, release, release_url FROM waited_movies ORDER BY imdb_id COLLATE "C"',
            );
            $query->execute();

            return array_map(
                self::movie(...),
                array_values(array_filter($query->fetchAll(PDO::FETCH_ASSOC), is_array(...))),
            );
        } catch (PDOException | JsonException $exception) {
            throw new RuntimeException('The movies could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function replace(array $movies): void
    {
        AtOnce::change($this->pdo, 'The movies', function () use ($movies): void {
            $this->pdo->exec('DELETE FROM waited_movies');
            $insert = $this->pdo->prepare(
                'INSERT INTO waited_movies (imdb_id, title, original_title, year, hungarian_title, names, titles_at,'
                . ' opens_on, cinema_title, release, release_url)'
                . ' VALUES (?, ?, ?, ?, ?, CAST(? AS jsonb), ?, ?, ?, ?, ?)',
            );
            foreach ($movies as $movie) {
                $insert->execute([
                    $movie->imdbId,
                    $movie->title,
                    $movie->originalTitle,
                    $movie->year,
                    $movie->hungarianTitle,
                    json_encode($movie->names),
                    Times::write($movie->titlesAt),
                    $movie->opensOn,
                    $movie->cinemaTitle,
                    $movie->release,
                    $movie->releaseUrl,
                ]);
            }
        });
    }

    /** @param array<array-key, mixed> $row */
    private static function movie(array $row): WaitedMovie
    {
        $text = static fn (string $name): ?string => is_string($row[$name] ?? null) ? $row[$name] : null;
        $id = $text('imdb_id') ?? '';
        $names = [];
        $stored = json_decode($text('names') ?? '[]', true);
        foreach (is_array($stored) ? $stored : [] as $name) {
            if (is_array($name) && is_string($name['title'] ?? null)) {
                $names[] = new MovieName($name['title'], ($name['shared'] ?? null) === true);
            }
        }
        if ($id === '' || $text('title') === null) {
            throw new RuntimeException('A stored movie is none');
        }

        return new WaitedMovie(
            $id,
            $text('title'),
            $text('original_title') ?? $text('title'),
            is_int($row['year'] ?? null) ? $row['year'] : null,
            $text('hungarian_title'),
            $names,
            Times::read($row['titles_at'] ?? null),
            $text('opens_on'),
            $text('cinema_title'),
            $text('release'),
            $text('release_url'),
        );
    }
}
