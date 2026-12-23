<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\AnimeUpload;
use App\Domain\AnimeUploads;
use PDO;
use PDOException;
use RuntimeException;

/** The uploads among the items the source `nyaa` keeps in the service's PostgreSQL database. */
final readonly class PostgresAnimeUploads implements AnimeUploads
{
    public function __construct(private PDO $pdo)
    {
    }

    public function kept(): array
    {
        try {
            $query = $this->pdo->prepare(
                'SELECT i.title, i.url, ' . Times::column('uploaded_at') . ' FROM (SELECT i.id, i.title, i.url,'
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
            $at = Times::read($row['uploaded_at'] ?? null);
            if (!is_string($row['title'] ?? null) || $at === null) {
                throw new RuntimeException('A stored item is no item');
            }
            $upload = AnimeUpload::from($row['title'], is_string($row['url'] ?? null) ? $row['url'] : null, $at);
            if ($upload !== null) {
                $uploads[] = $upload;
            }
        }

        return $uploads;
    }
}
