<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores; the contract's endpoints answered, and a note written
 * and read back through GraphQL. The rules are the features', the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = $kernel->handle(Requests::get('/metrics'));
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("sync_outbox_pending 0\n", (string) $metrics->getBody());
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "sync_list_notes"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testANoteWrittenIsReadBack(): void
    {
        $kernel = TestContainer::kernel();

        $kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { createSyncNote(input: {text: "Buy bread"}) { note { id } } }',
        ]));
        $list = $kernel->handle(
            Requests::json('/graphql/admin', ['query' => '{ syncNotes { nodes { text } totalCount } }']),
        );

        self::assertSame(
            ['data' => ['syncNotes' => ['nodes' => [['text' => 'Buy bread']], 'totalCount' => 1]]],
            Responses::json($list),
        );
    }
}
