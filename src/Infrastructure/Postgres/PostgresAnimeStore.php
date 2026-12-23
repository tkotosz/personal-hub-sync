<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\AnimeStore;
use App\Domain\ReleaseName;
use Closure;
use DateTimeImmutable;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;

/** The anime and the names they are uploaded under in the service's PostgreSQL database (`migrations/013-anime.sql`). */
final readonly class PostgresAnimeStore implements AnimeStore
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        return array_map(self::anime(...), $this->rows('SELECT * FROM anime ORDER BY id'));
    }

    public function replace(array $anime): void
    {
        $this->atOnce(function () use ($anime): void {
            $this->pdo->exec('DELETE FROM anime');
            $insert = $this->pdo->prepare(
                'INSERT INTO anime (id, title, english_title, names, format, starts_on, ends_on, finished, list,'
                . ' watched) VALUES (?, ?, ?, CAST(? AS jsonb), ?, ?, ?, ?, ?, ?)',
            );
            foreach ($anime as $one) {
                $insert->execute([
                    $one->id,
                    $one->title,
                    $one->englishTitle,
                    json_encode($one->names),
                    $one->format,
                    $one->startsOn,
                    $one->endsOn,
                    $one->finished ? 'true' : 'false',
                    $one->list?->value,
                    $one->watched,
                ]);
            }
        });
    }

    public function names(): array
    {
        return array_map(static function (array $row): ReleaseName {
            $seenAt = Times::read($row['seen_at'] ?? null);
            if (!is_string($row['name'] ?? null) || $seenAt === null) {
                throw new RuntimeException('A stored release name is none');
            }
            $id = $row['anime_id'] ?? null;

            return new ReleaseName(
                $row['name'],
                is_int($id) ? $id : null,
                $seenAt,
                ($row['chosen'] ?? null) === true,
            );
        }, $this->rows(
            'SELECT name, anime_id, chosen, ' . Times::column('seen_at')
            . ' FROM anime_release_names ORDER BY name COLLATE "C"',
        ));
    }

    public function see(array $names, DateTimeImmutable $forgetBefore): void
    {
        $this->atOnce(function () use ($names, $forgetBefore): void {
            $keep = $this->pdo->prepare(
                'INSERT INTO anime_release_names AS known (name, anime_id, chosen, seen_at) VALUES (?, ?, false, ?)'
                . ' ON CONFLICT (name) DO UPDATE SET seen_at = EXCLUDED.seen_at,'
                . ' anime_id = CASE WHEN known.chosen THEN known.anime_id ELSE EXCLUDED.anime_id END',
            );
            foreach ($names as $name) {
                $keep->execute([$name->name, $name->animeId, Times::write($name->seenAt)]);
            }
            $this->pdo->prepare('DELETE FROM anime_release_names WHERE NOT chosen AND seen_at < ?')
                ->execute([Times::write($forgetBefore)]);
        });
    }

    public function choose(string $name, int $animeId, DateTimeImmutable $at): void
    {
        $this->atOnce(function () use ($name, $animeId, $at): void {
            $this->pdo->prepare(
                'UPDATE anime_release_names SET chosen = false, anime_id = null WHERE chosen AND anime_id = ?',
            )->execute([$animeId]);
            $this->pdo->prepare(
                'INSERT INTO anime_release_names (name, anime_id, chosen, seen_at) VALUES (?, ?, true, ?)'
                . ' ON CONFLICT (name) DO UPDATE SET anime_id = EXCLUDED.anime_id, chosen = true',
            )->execute([$name, $animeId, Times::write($at)]);
        });
    }

    /** @return list<array<array-key, mixed>> */
    private function rows(string $sql): array
    {
        try {
            $query = $this->pdo->prepare($sql);
            $query->execute();

            return array_values(array_filter($query->fetchAll(PDO::FETCH_ASSOC), is_array(...)));
        } catch (PDOException $exception) {
            throw new RuntimeException('The anime could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * All of the change or nothing, in the transaction that is open or in one of its own.
     *
     * @param Closure(): void $change
     */
    private function atOnce(Closure $change): void
    {
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $change();
            if ($own) {
                $this->pdo->commit();
            }
        } catch (PDOException | JsonException $exception) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('The anime could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @param array<array-key, mixed> $row */
    private static function anime(array $row): Anime
    {
        $text = static fn (string $name): ?string => is_string($row[$name] ?? null) ? $row[$name] : null;
        $names = json_decode($text('names') ?? '[]', true);
        $id = $row['id'] ?? null;
        $watched = $row['watched'] ?? null;
        if (!is_int($id) || !is_int($watched) || $text('title') === null || !is_array($names)) {
            throw new RuntimeException('A stored anime is none');
        }

        return new Anime(
            $id,
            $text('title'),
            $text('english_title'),
            array_values(array_filter($names, is_string(...))),
            $text('format') ?? '',
            $text('starts_on'),
            $text('ends_on'),
            ($row['finished'] ?? null) === true,
            AnimeListStatus::tryFrom($text('list') ?? ''),
            $watched,
        );
    }
}
