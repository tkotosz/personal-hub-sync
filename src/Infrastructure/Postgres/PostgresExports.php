<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ListExports\ReadModel\ExportPage;
use App\Application\ListExports\ReadModel\ListedExports;
use App\Domain\Export;
use App\Domain\Exports;
use App\Domain\IncomingExport;
use App\Domain\SavedFile;
use App\Domain\Source;
use App\Domain\SourceName;
use App\Infrastructure\ExportReceived;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\preg_match;

/**
 * The exports recorded in the service's PostgreSQL database (`migrations/003-exports.sql`). A new
 * export and its `sync.export.received` event (into the outbox table, through the same connection)
 * are saved in one transaction, with the purge of the source's oldest records.
 */
final readonly class PostgresExports implements Exports, ListedExports
{
    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function keep(Source $source, IncomingExport $export, SavedFile $file, DateTimeImmutable $at): Export
    {
        $kept = new Export(Uuid7::at($at), $source->name, $export->name, $file, $export->rows, $at);
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $this->pdo->prepare(
                'INSERT INTO exports (id, source_id, name, file_id, path, rows, received_at)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?)',
            )->execute([$kept->id, $source->id, $kept->name, $file->id, $file->path, $kept->rows, Times::write($at)]);
            if ($source->announcing && $export->changed) {
                $this->events->record('sync.export.received', $kept->id, ExportReceived::data($kept));
            }
            $this->pdo->prepare(
                'DELETE FROM exports WHERE source_id = :source AND id NOT IN'
                . ' (SELECT id FROM exports WHERE source_id = :same_source ORDER BY id DESC LIMIT :keep)',
            )->execute(['source' => $source->id, 'same_source' => $source->id, 'keep' => $source->keep->count()]);
            if ($own) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($own) {
                $this->rollBackOwn();
            }
            throw new RuntimeException('The export could not be saved: ' . $exception->getMessage(), 0, $exception);
        }

        return $kept;
    }

    public function page(int $first, ?string $afterId, ?string $source): ExportPage
    {
        $where = [];
        $values = [];
        if ($source !== null) {
            $where[] = 's.name = :source';
            $values['source'] = $source;
        }
        $filter = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $total = $this->rows(
            "SELECT COUNT(*) AS total FROM exports e JOIN sources s ON s.id = e.source_id$filter",
            $values,
        );
        if ($afterId !== null && preg_match('/^[0-9a-f-]{36}$/i', $afterId) === 1) {
            $where[] = 'e.id < CAST(:after AS uuid)';
            $values['after'] = $afterId;
        }
        $rows = $this->rows(
            'SELECT e.id, s.name AS source, e.name, e.file_id, e.path, e.rows, ' . Times::column('received_at')
            . ' FROM exports e JOIN sources s ON s.id = e.source_id'
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY e.id DESC LIMIT :limit',
            [...$values, 'limit' => $first + 1],
        );
        $exports = array_map(self::stored(...), $rows);
        $count = $total[0]['total'] ?? 0;

        return new ExportPage(
            array_slice($exports, 0, $first),
            count($exports) > $first,
            is_numeric($count) ? (int) $count : 0,
        );
    }

    /**
     * @param array<string, string|int> $values by name
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $values): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            foreach ($values as $key => $value) {
                $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $statement->execute();
            $rows = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $named = [];
                foreach (is_array($row) ? $row : [] as $column => $value) {
                    $named[(string) $column] = $value;
                }
                $rows[] = $named;
            }

            return $rows;
        } catch (PDOException $exception) {
            throw new RuntimeException('The exports could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @param array<string, mixed> $row */
    private static function stored(array $row): Export
    {
        $id = $row['id'] ?? null;
        $source = SourceName::from(is_string($row['source'] ?? null) ? $row['source'] : '');
        $name = $row['name'] ?? null;
        $fileId = $row['file_id'] ?? null;
        $path = $row['path'] ?? null;
        $at = Times::read($row['received_at'] ?? null);
        if (
            !is_string($id) || $id === '' || !$source instanceof SourceName || !is_string($name) || $name === ''
            || !is_string($fileId) || $fileId === '' || !is_string($path) || $path === '' || $at === null
        ) {
            throw new RuntimeException('A stored export is not an export');
        }

        return new Export(
            $id,
            $source,
            $name,
            new SavedFile($fileId, $path),
            is_numeric($row['rows'] ?? null) ? (int) $row['rows'] : 0,
            $at,
        );
    }

    /** The transaction this store opened, rolled back (beginTransaction may have failed: then none is open). */
    private function rollBackOwn(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
