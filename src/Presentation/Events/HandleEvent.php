<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use App\Application\AcknowledgeNote\AcknowledgeNote;
use App\Application\AcknowledgeNote\Data\NoteCreated;
use CloudEvents\V1\CloudEventInterface;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The way in for events: each event the worker takes from the queue, handled once (deduplicated by
 * its id, in the work's transaction) by the use case for its type, inside a consumer span that
 * continues the trace of the change that recorded it. A use case's `BrokenPipe` throws, so the
 * message goes back on the queue and is tried again in a later round.
 */
final readonly class HandleEvent
{
    public function __construct(
        private Pipelines $pipelines,
        private Deduplication $once,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws Throwable what the work throws: the event stays on the queue */
    public function __invoke(CloudEventInterface $event): void
    {
        $parent = TraceContextPropagator::getInstance()->extract(array_filter([
            'traceparent' => $event->getExtension('traceparent'),
            'tracestate' => $event->getExtension('tracestate'),
        ], is_string(...)));
        $span = Globals::tracerProvider()->getTracer('sync')
            ->spanBuilder('consume ' . $event->getType())
            ->setSpanKind(SpanKind::KIND_CONSUMER)
            ->setParent($parent)
            ->startSpan();
        $scope = $span->activate();
        try {
            $ran = $this->once->once(Subscriptions::QUEUE, $event, $this->work(...));
            $this->logger->info($ran ? 'Event handled' : 'Event seen before: skipped', [
                'eventType' => $event->getType(),
                'eventId' => $event->getId(),
            ]);
        } catch (Throwable $exception) {
            $span->recordException($exception);
            $span->setStatus(StatusCode::STATUS_ERROR, $exception->getMessage());
            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /** @throws RuntimeException when the use case's store is down */
    private function work(CloudEventInterface $event): void
    {
        $result = match ($event->getType()) {
            'sync.note.created' => $this->pipelines->run(
                AcknowledgeNote::class,
                new NoteCreated((string) $event->getSubject(), $this->clock->now()),
            ),
            default => null, // bound by mistake: nothing to do
        };
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException(
                "Handling {$event->getType()} broke: {$result->exception->getMessage()}",
                0,
                $result->exception,
            );
        }
    }
}
