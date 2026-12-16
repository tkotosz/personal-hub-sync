<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AcknowledgeNote\AcknowledgeNote;
use App\Application\AcknowledgeNote\Data\Acknowledged;
use App\Application\AcknowledgeNote\Data\NoteCreated;
use App\Domain\Note;
use App\Infrastructure\InMemory\InMemoryNotes;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the AcknowledgeNote use case (features/acknowledge_note.feature). */
final class AcknowledgeNoteContext implements Context
{
    private ?Note $note = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotes $notes,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('its created event arrived')]
    #[When('its created event arrives')]
    public function itsCreatedEventArrives(): void
    {
        $this->note ??= $this->lastResult->value instanceof Note ? $this->lastResult->value : null;
        Assert::notNull($this->note, 'a note was written first');
        $this->lastResult->value = $this->pipelines->run(
            AcknowledgeNote::class,
            new NoteCreated($this->note->id, new DateTimeImmutable('2026-12-13T20:00:00Z')),
        );
    }

    #[Then('the note :text is acknowledged')]
    public function theNoteIsAcknowledged(string $text): void
    {
        $note = $this->notes->page(1, null)->notes[0] ?? null;
        Assert::notNull($note);
        Assert::same($note->text->asString(), $text);
        Assert::notNull($note->acknowledgedAt);
        Assert::eq($this->lastResult->value, new Acknowledged($note->id, true));
    }

    #[Then('the event changed nothing')]
    public function theEventChangedNothing(): void
    {
        Assert::notNull($this->note);
        Assert::eq($this->lastResult->value, new Acknowledged($this->note->id, false));
    }
}
