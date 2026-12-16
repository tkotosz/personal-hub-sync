<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\WriteNote\Data\NewNote;
use App\Application\WriteNote\WriteNote;
use App\Domain\Note;
use App\Infrastructure\InMemory\InMemoryNotes;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps more than one feature uses: notes written before the scenario's use case, and what is kept. */
final class NotesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotes $notes,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the owner wrote :text')]
    public function theOwnerWrote(string $text): void
    {
        $note = $this->pipelines->run(WriteNote::class, new NewNote($text));
        Assert::isInstanceOf($note, Note::class);
        $this->lastResult->value = $note;
    }

    #[Then('the note :text is kept')]
    public function theNoteIsKept(string $text): void
    {
        $texts = array_map(static fn (Note $n): string => $n->text->asString(), $this->notes->page(100, null)->notes);
        Assert::same($texts, [$text]);
    }

    #[Then('nothing is kept')]
    public function nothingIsKept(): void
    {
        Assert::same($this->notes->page(100, null)->totalCount, 0);
        Assert::same($this->notes->announced, []);
    }
}
