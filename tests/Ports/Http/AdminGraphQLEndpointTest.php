<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ListNotes\Data\NotesQuery;
use App\Application\ListNotes\ListNotes;
use App\Application\ListNotes\ReadModel\NotePage;
use App\Application\WriteNote\Data\NewNote;
use App\Application\WriteNote\WriteNote;
use App\Domain\InvalidText;
use App\Domain\Note;
use App\Domain\NoteText;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the GraphQL request read, the arguments made into the use cases'
 * commands, and each result and error answered in GraphQL's shape (user errors, GraphQL errors).
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    public function testTheArgumentsAreTheCommandAndTheNoteIsAnswered(): void
    {
        $write = StandIn::giving(self::note('Buy bread'));

        $answer = self::send(self::query(
            'mutation($t: String!) { createSyncNote(input: {text: $t}) '
            . '{ note { id text createdAt acknowledgedAt } userErrors { code } } }',
            ['t' => 'Buy bread'],
        ), [WriteNote::class => $write]);

        self::assertEquals(new NewNote('Buy bread'), $write->received());
        self::assertSame(['data' => ['createSyncNote' => [
            'note' => [
                'id' => '01a27107-56df-7b9b-a174-24084c7e6578',
                'text' => 'Buy bread',
                'createdAt' => '2026-12-13T20:10:36.127Z',
                'acknowledgedAt' => null,
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testARefusedTextIsAUserError(): void
    {
        $answer = self::send(
            self::query(
                'mutation { createSyncNote(input: {text: ""}) { note { id } userErrors { path code message } } }',
            ),
            [WriteNote::class => StandIn::giving(new InvalidText(''))],
        );

        self::assertSame(['data' => ['createSyncNote' => [
            'note' => null,
            'userErrors' => [[
                'path' => ['input', 'text'],
                'code' => 'INVALID_TEXT',
                'message' => 'A note is 1 to 500 characters, not only spaces.',
            ]],
        ]]], Responses::json($answer));
    }

    public function testAPageIsAConnectionWithItsCursor(): void
    {
        $list = StandIn::giving(new NotePage([self::note('Buy bread')], true, 7));

        $answer = self::send(
            self::query(
                '{ syncNotes(first: 1, after: "MDFhMjcxMDgtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDAw") '
                . '{ nodes { text } pageInfo { hasNextPage endCursor } totalCount } }',
            ),
            [ListNotes::class => $list],
        );

        self::assertEquals(new NotesQuery(1, '01a27108-0000-7000-8000-000000000000'), $list->received());
        self::assertSame(['data' => ['syncNotes' => [
            'nodes' => [['text' => 'Buy bread']],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'MDFhMjcxMDctNTZkZi03YjliLWExNzQtMjQwODRjN2U2NTc4'],
            'totalCount' => 7,
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('{ syncNotes { totalCount } }'),
            [ListNotes::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'FindPage'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testABodyThatIsNoGraphQLRequestIs400(): void
    {
        $answer = self::send(Requests::json('/graphql/admin', ['nothing' => 'here']), []);

        self::assertSame(400, Responses::status($answer));
        self::assertSame(
            ['errors' => [['message' => 'Expected a JSON body with a "query" string.']]],
            Responses::json($answer),
        );
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $json = Responses::json(self::send(self::query('{ _service { sdl } }'), []));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['data']['_service'] ?? null);
        self::assertIsString($json['data']['_service']['sdl'] ?? null);
        self::assertStringContainsString('type SyncNote', $json['data']['_service']['sdl']);
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    private static function note(string $text): Note
    {
        $note = NoteText::from($text);
        if (!$note instanceof NoteText) {
            throw new LogicException("$text is no note");
        }

        return new Note(
            '01a27107-56df-7b9b-a174-24084c7e6578',
            $note,
            new DateTimeImmutable('2026-12-13T20:10:36.127Z'),
        );
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): mixed
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
