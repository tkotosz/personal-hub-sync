<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ListNotes\Data\NotesQuery;
use App\Application\ListNotes\ListNotes;
use App\Application\WriteNote\Data\NewNote;
use App\Application\WriteNote\WriteNote;
use App\Domain\InvalidText;
use App\Domain\Note;
use DateTimeImmutable;
use DateTimeZone;
use PersonalHub\Sdk\GraphQL\Connection;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that
 * needs one resolved by running a use case. Expected problems come back as `userErrors`; a store
 * that is down (a `BrokenPipe`) is a GraphQL error, as the conventions say.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.syncNotes' => fn (mixed $root, array $args): array => $this->notes($args),
                'Mutation.createSyncNote' => fn (mixed $root, array $args): array => $this->createNote($args),
            ],
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function notes(array $args): array
    {
        $first = Connection::first(is_int($args['first'] ?? null) ? $args['first'] : null);
        $after = Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null);
        $page = $this->pipelines->run(ListNotes::class, new NotesQuery(max(1, min(100, $first)), $after));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The notes could not be read', 0, $page->exception);
        }
        $last = $page->notes === [] ? null : $page->notes[array_key_last($page->notes)];

        return [
            'nodes' => array_map(self::note(...), $page->notes),
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $last === null ? null : Connection::encodeCursor($last->id),
            ],
            'totalCount' => $page->totalCount,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function createNote(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $text = is_string($input['text'] ?? null) ? $input['text'] : '';
        $note = $this->pipelines->run(WriteNote::class, new NewNote($text));

        return match (true) {
            $note instanceof Note => ['note' => self::note($note), 'userErrors' => []],
            $note instanceof InvalidText => ['note' => null, 'userErrors' => [[
                'path' => ['input', 'text'],
                'code' => 'INVALID_TEXT',
                'message' => 'A note is 1 to 500 characters, not only spaces.',
            ]]],
            $note instanceof BrokenPipe => throw new RuntimeException(
                'The note could not be saved',
                0,
                $note->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private static function note(Note $note): array
    {
        return [
            'id' => $note->id,
            'text' => $note->text->asString(),
            'createdAt' => self::time($note->createdAt),
            'acknowledgedAt' => $note->acknowledgedAt === null ? null : self::time($note->acknowledgedAt),
        ];
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
