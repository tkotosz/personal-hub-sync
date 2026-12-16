<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Notices;
use App\Domain\Problem;
use App\Domain\Source;
use DateTimeZone;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The owner told through the notifier (personal-hub `contract/notifications.md`): a
 * `sync.notification.requested` event in the outbox, recorded with the change being saved. Its
 * dedupe key names the source and its failing streak, so one streak is told once.
 */
final readonly class PostgresNotices implements Notices
{
    public function __construct(private EventRecorder $events)
    {
    }

    public function tell(Source $source, Problem $problem): void
    {
        $since = ($source->status->failingSince ?? $problem->at)->setTimezone(new DateTimeZone('UTC'));
        try {
            $this->events->record('sync.notification.requested', $source->id, [
                'dedupeKey' => "source-failing:{$source->id}:{$since->format('Y-m-d\TH:i:s')}",
                'title' => "{$source->name->asString()} is not fetched",
                'text' => mb_strimwidth("{$problem->message}. {$problem->whatToDo}", 0, 300, '…'),
                'link' => "/sources?source={$source->id}",
                'urgency' => 'normal',
            ]);
        } catch (Throwable $exception) {
            throw new RuntimeException('The notice could not be recorded: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
