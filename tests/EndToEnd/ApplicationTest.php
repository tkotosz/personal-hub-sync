<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Teletal;
use App\Infrastructure\InMemory\InMemoryFeeds;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores; the contract's endpoints answered, and a feed added,
 * fetched and its items read back through GraphQL. The rules are the features', the answers the
 * port tests'.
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
        self::assertStringContainsString("sync_sources_failing 0\n", (string) $metrics->getBody());
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "sync_items"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    /** @return iterable<string, array{string, string, ?string}> */
    public static function calendars(): iterable
    {
        yield 'the US, from TMDB' => ['US', 'TMDB', 'tmdb'];
        yield 'Hungary, from its distributors' => ['HU', 'HUCINEMA', null];
    }

    #[DataProvider('calendars')]
    public function testACountrysCalendarStartsOffAndFetchNowQueuesIt(
        string $region,
        string $kind,
        ?string $connection,
    ): void {
        $kernel = TestContainer::kernel();
        $calendar = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => "{ syncReleases(region: $region, first: 5) { source { id enabled connection kind }"
                . ' totalCount refreshedAt failed } }',
        ])));
        $id = self::at($calendar, 'data', 'syncReleases', 'source', 'id');
        self::assertIsString($id);
        self::assertSame(['data' => ['syncReleases' => [
            'source' => ['id' => $id, 'enabled' => false, 'connection' => $connection, 'kind' => $kind],
            'totalCount' => 0, 'refreshedAt' => null, 'failed' => false,
        ]]], $calendar);
        $queued = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($id: ID!) { fetchSyncSource(id: $id) { queued announced source { fetchAsked } } }',
            'variables' => ['id' => $id],
        ])));
        self::assertSame(['data' => ['fetchSyncSource' => [
            'queued' => true, 'announced' => false, 'source' => ['fetchAsked' => true],
        ]]], $queued);
    }

    public function testTeletalStartsOffWithoutMenusAndFetchNowQueuesIt(): void
    {
        $kernel = TestContainer::kernel();
        $weeks = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ syncTeletalWeeks { weeks { week } source { id enabled connection kind } }'
                . ' syncTeletalMenu(week: "2026-W51") { code } }',
        ])));
        $id = Teletal::SOURCE_ID;
        self::assertSame(['data' => [
            'syncTeletalWeeks' => ['weeks' => [], 'source' => [
                'id' => $id, 'enabled' => false, 'connection' => null, 'kind' => 'TELETAL',
            ]],
            'syncTeletalMenu' => null,
        ]], $weeks);
        $queued = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($id: ID!) { fetchSyncSource(id: $id) { queued } }',
            'variables' => ['id' => $id],
        ])));
        self::assertSame(['data' => ['fetchSyncSource' => ['queued' => true]]], $queued);
    }

    public function testAFeedAddedAndFetchedIsReadBack(): void
    {
        $kernel = TestContainer::kernel();
        $kernel->container()->get(InMemoryFeeds::class)->give('https://telex.hu/rss', new IncomingItems([
            new IncomingItem('2', 'Második', 'https://telex.hu/2', null),
            new IncomingItem('1', 'Első', 'https://telex.hu/1', null),
        ]));

        $added = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { addSyncFeed(input: {name: "telex", url: "https://telex.hu/rss"})'
                . ' { source { id } } }',
        ])));
        $id = self::at($added, 'data', 'addSyncFeed', 'source', 'id');
        self::assertIsString($id);
        $fetched = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation($id: ID!) { fetchSyncSource(id: $id) { newItems { title } announced } }',
            'variables' => ['id' => $id],
        ])));
        $list = Responses::json($kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ syncItems(source: "telex") { nodes { title } totalCount } }',
        ])));

        self::assertSame(['data' => ['fetchSyncSource' => [
            'newItems' => [['title' => 'Első'], ['title' => 'Második']],
            'announced' => false,
        ]]], $fetched);
        self::assertSame(
            ['data' => ['syncItems' => ['nodes' => [['title' => 'Második'], ['title' => 'Első']], 'totalCount' => 2]]],
            $list,
        );
    }

    /** The value at the path in a JSON answer, or null when it is not there. */
    private static function at(mixed $json, string ...$path): mixed
    {
        foreach ($path as $key) {
            $json = is_array($json) ? ($json[$key] ?? null) : null;
        }

        return $json;
    }
}
