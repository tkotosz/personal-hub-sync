<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Manga;
use App\Domain\MangaRelease;
use App\Domain\MangaSeries;
use App\Domain\MangaStore;
use DateTimeImmutable;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;

/** The manga being read in the service's PostgreSQL database (`migrations/018-manga.sql`). */
final readonly class PostgresMangaStore implements MangaStore
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        try {
            $query = $this->pdo->prepare(
                'SELECT id, title, english_title, names, format, year, chapters_read, series, candidates, latest, '
                . Times::column('searched_at') . ' FROM manga ORDER BY id',
            );
            $query->execute();

            return array_map(
                self::manga(...),
                array_values(array_filter($query->fetchAll(PDO::FETCH_ASSOC), is_array(...))),
            );
        } catch (PDOException | JsonException $exception) {
            throw new RuntimeException('The manga could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function follow(array $reading): void
    {
        AtOnce::change($this->pdo, 'The manga', function () use ($reading): void {
            $ids = json_encode(array_map(static fn (Manga $one): int => $one->id, $reading));
            $this->pdo->prepare(
                'DELETE FROM manga WHERE id NOT IN (SELECT CAST(value AS integer)'
                . ' FROM jsonb_array_elements_text(CAST(? AS jsonb)))',
            )->execute([$ids]);
            $insert = $this->pdo->prepare(
                'INSERT INTO manga (id, title, english_title, names, format, year, chapters_read)'
                . ' VALUES (?, ?, ?, CAST(? AS jsonb), ?, ?, ?) ON CONFLICT (id) DO UPDATE SET'
                . ' title = EXCLUDED.title, english_title = EXCLUDED.english_title, names = EXCLUDED.names,'
                . ' format = EXCLUDED.format, year = EXCLUDED.year, chapters_read = EXCLUDED.chapters_read',
            );
            foreach ($reading as $one) {
                $insert->execute([
                    $one->id,
                    $one->title,
                    $one->englishTitle,
                    json_encode($one->names),
                    $one->format,
                    $one->year,
                    $one->chaptersRead,
                ]);
            }
        });
    }

    public function keep(array $manga): void
    {
        AtOnce::change($this->pdo, 'The manga', function () use ($manga): void {
            $update = $this->pdo->prepare(
                'UPDATE manga SET series = CAST(? AS jsonb), candidates = CAST(? AS jsonb), latest = CAST(? AS jsonb),'
                . ' searched_at = ? WHERE id = ?',
            );
            foreach ($manga as $one) {
                $update->execute([
                    $one->series === null ? null : json_encode($one->series),
                    json_encode($one->candidates),
                    $one->latest === null ? null : json_encode([
                        'id' => $one->latest->id,
                        'chapter' => $one->latest->chapter,
                        'groups' => $one->latest->groups,
                        'at' => $one->latest->at->format(DATE_ATOM),
                    ]),
                    Times::write($one->searchedAt),
                    $one->id,
                ]);
            }
        });
    }

    /** @param array<array-key, mixed> $row */
    private static function manga(array $row): Manga
    {
        $text = static fn (string $name): ?string => is_string($row[$name] ?? null) ? $row[$name] : null;
        $id = $row['id'] ?? null;
        $read = $row['chapters_read'] ?? null;
        if (!is_int($id) || !is_int($read) || $text('title') === null) {
            throw new RuntimeException('A stored manga is none');
        }

        return new Manga(
            $id,
            $text('title'),
            $text('english_title'),
            array_values(array_filter(self::json($text('names')), is_string(...))),
            $text('format') ?? '',
            is_int($row['year'] ?? null) ? $row['year'] : null,
            $read,
            self::series(self::json($text('series'))),
            array_values(array_filter(array_map(
                static fn (mixed $one): ?MangaSeries => is_array($one) ? self::series($one) : null,
                self::json($text('candidates')),
            ))),
            Times::read($row['searched_at'] ?? null),
            self::release(self::json($text('latest'))),
        );
    }

    /** @return array<array-key, mixed> */
    private static function json(?string $json): array
    {
        $data = $json === null ? [] : json_decode($json, true);

        return is_array($data) ? $data : [];
    }

    /** @param array<array-key, mixed> $data */
    private static function series(array $data): ?MangaSeries
    {
        $text = static fn (string $name): string => is_string($data[$name] ?? null) ? $data[$name] : '';

        return is_int($data['id'] ?? null) ? new MangaSeries(
            $data['id'],
            $text('title'),
            $text('foundAs'),
            $text('type'),
            is_int($data['year'] ?? null) ? $data['year'] : null,
            $text('url'),
        ) : null;
    }

    /** @param array<array-key, mixed> $data */
    private static function release(array $data): ?MangaRelease
    {
        $at = DateTimeImmutable::createFromFormat(DATE_ATOM, is_string($data['at'] ?? null) ? $data['at'] : '');

        return is_int($data['id'] ?? null) && $at !== false ? new MangaRelease(
            $data['id'],
            is_string($data['chapter'] ?? null) ? $data['chapter'] : '',
            array_values(array_filter(is_array($data['groups'] ?? null) ? $data['groups'] : [], is_string(...))),
            $at,
        ) : null;
    }
}
