<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ListNotes\ReadModel\ListedNotes;
use App\Application\ListNotes\ReadModel\NotePage;
use App\Domain\Note;
use App\Domain\Notes;
use App\Domain\NoteText;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The notes in the service's PostgreSQL database (`migrations/001-notes.sql`). A new note and its
 * `sync.note.created` event (into the outbox table, through the same connection) are saved in
 * one transaction.
 */
final readonly class PostgresNotes implements Notes, ListedNotes
{
    /** how a time is written to the database: UTC, microseconds */
    private const string TIME = 'Y-m-d H:i:s.uP';

    /** how a time is read back: PostgreSQL's to_char() pattern, and PHP's for it */
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function add(NoteText $text, DateTimeImmutable $at): Note
    {
        $note = new Note(Uuid7::at($at), $text, $at);
        // An event handler runs inside the transaction of its deduplication: the note and its
        // event then join that one; otherwise they get a transaction of their own.
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $this->pdo->prepare('INSERT INTO notes (id, text, created_at) VALUES (?, ?, ?)')
                ->execute([$note->id, $text->asString(), $at->format(self::TIME)]);
            $this->events->record('sync.note.created', $note->id, ['id' => $note->id]);
            if ($own) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($own) {
                $this->rollBackOwn();
            }
            throw new RuntimeException('The notes could not be saved: ' . $exception->getMessage(), 0, $exception);
        }

        return $note;
    }

    public function acknowledge(string $id, DateTimeImmutable $at): bool
    {
        try {
            $update = $this->pdo->prepare(
                'UPDATE notes SET acknowledged_at = ? WHERE id = ? AND acknowledged_at IS NULL',
            );
            $update->execute([$at->format(self::TIME), $id]);

            return $update->rowCount() > 0;
        } catch (PDOException $exception) {
            throw new RuntimeException('The notes could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function page(int $first, ?string $afterId): NotePage
    {
        try {
            $rows = $this->pdo->prepare(
                "SELECT id, text, to_char(created_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS created_at, '
                . "to_char(acknowledged_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS acknowledged_at FROM notes'
                . ($afterId === null ? '' : ' WHERE id < CAST(:after AS uuid)')
                . ' ORDER BY id DESC LIMIT :limit',
            );
            if ($afterId !== null) {
                $rows->bindValue('after', $afterId);
            }
            $rows->bindValue('limit', $first + 1, PDO::PARAM_INT);
            $rows->execute();
            $notes = [];
            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $notes[] = self::note(is_array($row) ? $row : []);
            }
            $total = $this->pdo->query('SELECT COUNT(*) FROM notes');
        } catch (PDOException $exception) {
            throw new RuntimeException('The notes could not be read: ' . $exception->getMessage(), 0, $exception);
        }

        return new NotePage(
            array_slice($notes, 0, $first),
            count($notes) > $first,
            $total === false ? 0 : (int) $total->fetchColumn(),
        );
    }

    /** @param array<array-key, mixed> $row */
    private static function note(array $row): Note
    {
        $text = NoteText::from(is_string($row['text'] ?? null) ? $row['text'] : '');
        if (!$text instanceof NoteText || !is_string($row['id'] ?? null) || $row['id'] === '') {
            throw new RuntimeException('A stored note is not a note');
        }

        return new Note(
            $row['id'],
            $text,
            self::time($row['created_at'] ?? null) ?? throw new RuntimeException('A stored note has no time'),
            self::time($row['acknowledged_at'] ?? null),
        );
    }

    private static function time(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }

    /** The transaction this store opened, rolled back (beginTransaction may have failed: then none is open). */
    private function rollBackOwn(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
