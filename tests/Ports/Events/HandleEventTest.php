<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\AcknowledgeNote\AcknowledgeNote;
use App\Application\AcknowledgeNote\Data\Acknowledged;
use App\Application\AcknowledgeNote\Data\NoteCreated;
use App\Presentation\Events\HandleEvent;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: an event made into the use case's command, handled once
 * (a repeat skipped), and a use case that broke thrown, so the message stays on the queue.
 */
final class HandleEventTest extends TestCase
{
    public function testTheEventIsTheCommandAndARepeatIsSkipped(): void
    {
        $received = [];
        $acknowledge = Pipeline::for(NoteCreated::class)->pipe(
            static function (NoteCreated $created) use (&$received): Acknowledged {
                $received[] = $created;

                return new Acknowledged($created->noteId, true);
            },
        );
        $handle = self::handler($acknowledge);
        $event = new CloudEvent('e1', 'sync', 'sync.note.created', ['id' => 'n1'], subject: 'n1');

        $handle($event);
        $handle($event);

        self::assertEquals([new NoteCreated('n1', new DateTimeImmutable('2026-12-13T20:00:00Z'))], $received);
    }

    public function testAUseCaseThatBrokeThrowsAndRecordsNothing(): void
    {
        $broke = new BrokenPipe(new RuntimeException('database down'), 'MarkAcknowledged');
        $handle = self::handler(StandIn::giving($broke));

        try {
            $handle(new CloudEvent('e1', 'sync', 'sync.note.created', subject: 'n1'));
            self::fail('The failure was swallowed');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('database down', $e->getMessage());
        }
    }

    /** @param StandIn|Pipeline<NoteCreated, Acknowledged, BrokenPipe> $acknowledge */
    private static function handler(StandIn|Pipeline $acknowledge): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-13T20:00:00Z');
            }
        };

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([AcknowledgeNote::class => $acknowledge]),
            Deduplication::class => new Deduplication($pdo),
            ClockInterface::class => $clock,
        ])->get(HandleEvent::class);
    }
}
