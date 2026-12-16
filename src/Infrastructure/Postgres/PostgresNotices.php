<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Notices;
use App\Domain\Problem;
use App\Domain\Source;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The owner told through the notifier (personal-hub `contract/notifications.md`): a
 * `sync.notification.requested` event in the outbox, in a transaction of its own (or the one
 * open). Its dedupe key names the source and its failing streak, so the notifier sends one streak
 * once even when the status saved after it is lost and the notice asked again.
 */
final readonly class PostgresNotices implements Notices
{
    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function tell(Source $source, Problem $problem): void
    {
        $since = ($source->status->failingSince ?? $problem->at)->setTimezone(new DateTimeZone('UTC'));
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $this->events->record('sync.notification.requested', $source->id, [
                'dedupeKey' => "source-failing:{$source->id}:{$since->format('Y-m-d\TH:i:s')}",
                'title' => "{$source->name->asString()} is not fetched",
                'text' => mb_strimwidth("{$problem->message}. {$problem->whatToDo}", 0, 300, '…'),
                'link' => "/sources?source={$source->id}",
                'urgency' => 'normal',
            ]);
            if ($own) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($own) {
                $this->rollBackOwn();
            }
            throw new RuntimeException('The notice could not be recorded: ' . $exception->getMessage(), 0, $exception);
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
