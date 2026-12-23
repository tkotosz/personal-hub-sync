<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\MovieUpload;
use App\Domain\MovieUploads;
use PDO;
use PDOException;
use RuntimeException;

/** The movie uploads among the items the source `ncore` keeps in the service's PostgreSQL database. */
final readonly class PostgresMovieUploads implements MovieUploads
{
    public function __construct(private PDO $pdo)
    {
    }

    public function kept(): array
    {
        try {
            $query = $this->pdo->prepare(
                'SELECT i.title, i.url, i.category, ' . Times::column('uploaded_at') . ' FROM (SELECT i.id, i.title,'
                . " i.url, i.fields->'category'->>0 AS category,"
                . ' COALESCE(i.published_at, i.first_seen_at) AS uploaded_at FROM items i'
                . ' JOIN sources s ON s.id = i.source_id WHERE s.name = ?) i ORDER BY i.id',
            );
            $query->execute([self::SOURCE]);
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            throw new RuntimeException('The uploads could not be read: ' . $exception->getMessage(), 0, $exception);
        }
        $uploads = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $text = static fn (string $name): ?string => is_string($row[$name] ?? null) ? $row[$name] : null;
            $at = Times::read($row['uploaded_at'] ?? null);
            if ($text('title') === null || $at === null) {
                throw new RuntimeException('A stored item is no item');
            }
            $uploads[] = MovieUpload::from($text('title'), $text('category'), $text('url'), $at);
        }

        return array_values(array_filter($uploads));
    }
}
