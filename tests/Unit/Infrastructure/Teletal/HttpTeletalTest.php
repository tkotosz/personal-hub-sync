<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Teletal;

use App\Domain\FetchProblem;
use App\Domain\TeletalDetails;
use App\Domain\TeletalMenu;
use App\Domain\TeletalWeek;
use App\Infrastructure\Teletal\AllergenWords;
use App\Infrastructure\Teletal\DishPage;
use App\Infrastructure\Teletal\HttpTeletal;
use App\Infrastructure\Teletal\MenuSheet;
use App\Tests\Support\MenuFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** Unit tests of asking Teletál: what is asked for, and what goes wrong there. */
final class HttpTeletalTest extends TestCase
{
    private const string FILES = 'https://www.teletal.hu/etlap_letoltes/';

    public function testOnlyNewAndChangedMenusAreSent(): void
    {
        $asked = [];
        $answers = [
            new MockResponse('', ['http_code' => 304]),
            new MockResponse(self::file(1), ['response_headers' => ['ETag: "new"']]),
            new MockResponse('Not Found', ['http_code' => 404]),
        ];
        $client = new MockHttpClient(static function (
            string $method,
            string $url,
            array $options
        ) use (
            &$asked,
            &$answers,
        ): MockResponse {
            $headers = json_encode($options['headers'] ?? []);
            $asked[] = "$method $url" . (str_contains($headers, 'if-none-match: \\"old\\"') ? ' if not old' : '');

            return array_shift($answers) ?? new MockResponse('', ['http_code' => 500]);
        });
        $weeks = [new TeletalWeek(2026, 53), new TeletalWeek(2027, 1), new TeletalWeek(2027, 2)];

        $read = self::teletal($client)->menus($weeks, ['2026-W53' => '"old"']);

        self::assertNull($read->problem);
        self::assertSame(
            ['2027-W01 "new"'],
            array_map(
                static fn (TeletalMenu $menu): string => "{$menu->week->asString()} $menu->version",
                $read->menus,
            ),
        );
        self::assertSame([
            'GET ' . self::FILES . 'Etlap_2026_53_hu.xls if not old',
            'GET ' . self::FILES . 'Etlap_2027_1_hu.xls',
            'GET ' . self::FILES . 'Etlap_2027_2_hu.xls',
        ], $asked);
    }

    public function testAMenuThatCantBeReadKeepsNoOtherFromBeingRead(): void
    {
        $read = self::teletal(new MockHttpClient([
            new MockResponse('<html></html>'),
            new MockResponse(self::file(2)),
        ]))->menus([new TeletalWeek(2027, 1), new TeletalWeek(2027, 2)], []);

        self::assertSame("The menu of 2027-W01 can't be read: it is no Excel file (.xls)", $read->problem?->message);
        self::assertCount(1, $read->menus);
    }

    /**
     * @param list<MockResponse> $answers
     * @param non-empty-string $message
     */
    #[DataProvider('problems')]
    public function testWhatGoesWrongIsAProblem(array $answers, string $message): void
    {
        $client = new MockHttpClient($answers);
        $read = self::teletal($client)->menus([new TeletalWeek(2027, 1), new TeletalWeek(2027, 2)], []);

        self::assertStringStartsWith($message, $read->problem->message ?? '');
        self::assertSame(count($answers), $client->getRequestsCount());
    }

    /** @return iterable<string, array{list<MockResponse>, non-empty-string}> */
    public static function problems(): iterable
    {
        yield 'the site is down: the other weeks are not asked for' => [
            [new MockResponse([new TransportException('Could not resolve host')])],
            'Teletál did not answer',
        ];
        yield 'the site refuses' => [[new MockResponse('', ['http_code' => 503])], 'Teletál answered HTTP 503'];
        yield 'the file is huge' => [
            [new MockResponse(array_fill(0, 6, str_repeat('x', 1_000_000)))],
            'An answer of Teletál is larger than 5 MB',
        ];
        yield 'the files are gone' => [
            [new MockResponse('', ['http_code' => 404]), new MockResponse('', ['http_code' => 404])],
            'Teletál has no menu for this week or the next ones',
        ];
        yield 'the files moved' => [
            [
                new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: https://other.example/']]),
                new MockResponse('', ['http_code' => 404]),
            ],
            "The menu of 2027-W01 can't be read: HTTP 302",
        ];
    }

    public function testTheDetailsOfADish(): void
    {
        $page = new MockResponse('<h1 class="uk-article-title">Leves</h1><span class="en_adag">200 kcal</span>');

        $details = self::teletal(new MockHttpClient([$page]))->details(new TeletalWeek(2027, 1), 3, 'A1');

        self::assertInstanceOf(TeletalDetails::class, $details);
        self::assertSame(200.0, $details->kcal());
        self::assertSame(
            'https://www.teletal.hu/ajax/kodinfo?ev=2027&het=1&tipus=1&nap=3&kod=A1',
            $page->getRequestUrl(),
        );
    }

    public function testADishThatDoesNotComeIsAProblem(): void
    {
        $teletal = self::teletal(new MockHttpClient([
            new MockResponse('<p>Hiba</p>'),
            new MockResponse('', ['http_code' => 404]),
            new MockResponse('', ['http_code' => 500]),
        ]));
        $messages = [];
        foreach ([1, 2, 3] as $day) {
            $problem = $teletal->details(new TeletalWeek(2027, 1), $day, 'A1');
            self::assertInstanceOf(FetchProblem::class, $problem);
            $messages[] = $problem->message;
        }

        self::assertSame([
            "Teletál's answer is no page of a dish",
            'Teletál answered HTTP 404',
            'Teletál answered HTTP 500',
        ], $messages);
    }

    private static function teletal(MockHttpClient $client): HttpTeletal
    {
        return new HttpTeletal($client, new MenuSheet(), new DishPage(new AllergenWords()));
    }

    private static function file(int $week): string
    {
        return MenuFile::of($week, [['A1', 'Levesek', '', 'répaleves']], ['A1' => [900]]);
    }
}
