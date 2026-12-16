<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\WriteNote\Data\NewNote;
use App\Application\WriteNote\WriteNote;
use App\Domain\InvalidText;
use App\Domain\Note;
use App\Infrastructure\InMemory\InMemoryNotes;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the WriteNote use case (features/write_note.feature). */
final class WriteNoteContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotes $notes,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner writes :text')]
    public function theOwnerWrites(string $text): void
    {
        $this->lastResult->value = $this->pipelines->run(WriteNote::class, new NewNote($text));
    }

    #[When('the owner writes a text of :length characters')]
    public function theOwnerWritesATextOf(int $length): void
    {
        $this->theOwnerWrites(str_repeat('a', $length));
    }

    #[Then('a note is kept')]
    public function aNoteIsKept(): void
    {
        Assert::isInstanceOf($this->lastResult->value, Note::class);
        Assert::same($this->notes->page(100, null)->totalCount, 1);
    }

    #[Then('it is announced')]
    public function itIsAnnounced(): void
    {
        $note = $this->lastResult->value;
        Assert::isInstanceOf($note, Note::class);
        Assert::same($this->notes->announced, ["sync.note.created $note->id"]);
    }

    #[Then('the note is refused')]
    public function theNoteIsRefused(): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidText::class);
    }
}
