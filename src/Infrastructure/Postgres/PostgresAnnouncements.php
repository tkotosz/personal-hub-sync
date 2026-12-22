<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Announcements;
use App\Domain\Problem;
use App\Domain\Source;
use PDO;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * `sync.source.failed` and `sync.source.recovered` in the outbox, in a transaction of their own (or
 * the one open).
 */
final readonly class PostgresAnnouncements implements Announcements
{
    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function failed(Source $source, Problem $problem): void
    {
        $this->record('sync.source.failed', $source, [
            'problem' => $problem->message,
            'ownerMustAct' => $problem->ownerMustAct,
        ]);
    }

    public function recovered(Source $source): void
    {
        $this->record('sync.source.recovered', $source, []);
    }

    /** @param array<string, string|bool> $more */
    private function record(string $type, Source $source, array $more): void
    {
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $this->events->record($type, $source->id, [
                'id' => $source->id,
                'source' => $source->name->asString(),
                ...$more,
            ]);
            if ($own) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($own) {
                $this->rollBackOwn();
            }
            throw new RuntimeException("$type could not be recorded: " . $exception->getMessage(), 0, $exception);
        }
    }

    /** The transaction this store opened, rolled back (beginTransaction may have failed: then none is open). */
    private function rollBackOwn(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
