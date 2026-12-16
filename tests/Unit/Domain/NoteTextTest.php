<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidText;
use App\Domain\NoteText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A unit test of a value object's edges: what the features don't spell out character by character. */
final class NoteTextTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function notes(): iterable
    {
        yield 'one character' => ['a'];
        yield '500 characters' => [str_repeat('a', 500)];
        yield '500 characters of several bytes each' => [str_repeat('ő', 500)];
        yield 'spaces around words' => ['  a note  '];
    }

    /** @return iterable<string, array{string}> */
    public static function notNotes(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield 'a tab and a newline' => ["\t\n"];
        yield '501 characters' => [str_repeat('a', 501)];
    }

    #[DataProvider('notes')]
    public function testANoteIsKeptAsWritten(string $text): void
    {
        $note = NoteText::from($text);

        self::assertInstanceOf(NoteText::class, $note);
        self::assertSame($text, $note->asString());
    }

    #[DataProvider('notNotes')]
    public function testATextThatIsNoNotesIsRefused(string $text): void
    {
        self::assertEquals(new InvalidText($text), NoteText::from($text));
    }

    public function testTextsAreEqualWhenTheyAreTheSame(): void
    {
        $a = NoteText::from('a');
        $b = NoteText::from('b');
        self::assertInstanceOf(NoteText::class, $a);
        self::assertInstanceOf(NoteText::class, $b);

        self::assertTrue($a->equals(NoteText::from('a') instanceof NoteText ? NoteText::from('a') : $b));
        self::assertFalse($a->equals($b));
    }
}
