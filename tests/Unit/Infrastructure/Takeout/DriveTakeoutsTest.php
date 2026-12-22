<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Takeout;

use App\Domain\FetchProblem;
use App\Domain\TakeoutFolder;
use App\Domain\WaitingTakeout;
use App\Infrastructure\Takeout\DriveTakeouts;
use App\Tests\Support\TestClock;
use Closure;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\parse_url;

/** Unit tests of the Takeouts in Drive on a stand-in HTTP client playing connections and Drive's API. */
final class DriveTakeoutsTest extends TestCase
{
    /** @var list<array{string, string, array<array-key, mixed>, string}> method, path, query and body asked of Drive */
    private array $asked = [];

    public function testWhatWaitsInEveryTakeoutFolderIsFoundWithItsNewestMoment(): void
    {
        $waiting = $this->drive(static fn (string $method, string $path, array $query): array => match (true) {
            str_contains(self::text($query, 'q'), "name = 'Takeout'") => ['files' => [
                self::file('folder-1', 'Takeout'), self::file('folder-2', 'Takeout'),
            ]],
            str_contains(self::text($query, 'q'), "'folder-1' in parents") && !isset($query['pageToken']) => [
                'files' => [self::file('a', 'takeout-x-1-001.zip', '2027-01-20T07:00:00.000Z')],
                'nextPageToken' => 'more',
            ],
            self::text($query, 'pageToken') === 'more' => [
                'files' => [self::file('b', 'takeout-x-1-002.zip', '2027-01-20T09:00:00.000Z')],
            ],
            default => ['files' => [self::file('c', 'takeout-x-1-003.zip', '2027-01-20T08:00:00.000Z')]],
        })->waiting();

        self::assertEquals(new WaitingTakeout(
            ['a' => 'takeout-x-1-001.zip', 'b' => 'takeout-x-1-002.zip', 'c' => 'takeout-x-1-003.zip'],
            new DateTimeImmutable('2027-01-20T09:00:00.000Z'),
        ), $waiting);
        foreach ($this->asked as [$method, , $query]) {
            self::assertSame('GET', $method);
            self::assertStringEndsWith(' and trashed = false', self::text($query, 'q'));
        }
        self::assertStringContainsString("'root' in parents", self::text($this->asked[0][2], 'q'));
    }

    public function testNothingWaitsWithoutAFolderOrInAnEmptyOne(): void
    {
        self::assertNull($this->drive(static fn (): array => ['files' => []])->waiting());
        self::assertNull($this->drive(static fn (string $method, string $path, array $query): array => [
            'files' => str_contains(self::text($query, 'q'), 'name =') ? [self::file('folder-1', 'Takeout')] : [],
        ])->waiting());
    }

    public function testTheNewestFolderMadeAfterAMomentIsFound(): void
    {
        $drive = $this->drive(static fn (): array => ['files' => [
            self::file('old', '2026-12-20', '2026-12-20T08:00:00.000Z'),
            self::file('new', '2027-01-20', '2027-01-20T08:00:00.000Z'),
            self::file('same', '2027-01-01', '2027-01-01T08:00:00.000Z'),
        ]]);

        $new = new TakeoutFolder('new', 'photos/imports/2027-01-20', '2027-01-20T08:00:00.000Z');
        self::assertEquals($new, $drive->begun('2027-01-01T08:00:00.000Z'));
        self::assertEquals($new, $drive->begun(null));
        self::assertNull($drive->begun('2027-01-20T08:00:00.000Z'));
        $search = self::text($this->asked[0][2], 'q');
        self::assertStringContainsString("createdTime > '2027-01-01T08:00:00.000Z'", $search);
        self::assertStringContainsString("key='hubTakeout' and value='sync'", $search);
        self::assertStringNotContainsString('createdTime >', self::text($this->asked[1][2], 'q'));
    }

    public function testAFolderIsMadeInTheHubsImports(): void
    {
        $folder = $this->drive(static fn (string $method, string $path, array $query): array => match (true) {
            $method === 'POST' => self::file('made', '2027-01-20', '2027-01-20T15:00:00.000Z'),
            str_contains(self::text($query, 'q'), "'root' in") => ['files' => [self::file('hub', 'personal-hub')]],
            str_contains(self::text($query, 'q'), "'hub' in") => ['files' => [self::file('photos-id', 'photos')]],
            default => ['files' => [self::file('imports-id', 'imports')]],
        })->begin('2027-01-20');

        self::assertEquals(
            new TakeoutFolder('made', 'photos/imports/2027-01-20', '2027-01-20T15:00:00.000Z'),
            $folder,
        );
        self::assertStringContainsString("name = 'photos' and 'hub' in parents", self::text($this->asked[1][2], 'q'));
        self::assertStringContainsString("name = 'imports' and 'photos-id' in", self::text($this->asked[2][2], 'q'));
        self::assertJsonStringEqualsJsonString(json_encode([
            'name' => '2027-01-20', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['imports-id'],
            'appProperties' => ['hubTakeout' => 'sync'],
        ]), $this->asked[3][3]);
    }

    public function testWithoutTheHubsFolderTheOwnerMustAct(): void
    {
        $problem = $this->drive(static fn (): array => ['files' => []])->begin('2027-01-20');

        self::assertInstanceOf(FetchProblem::class, $problem);
        self::assertTrue($problem->ownerMustAct);
        self::assertStringContainsString('personal-hub/photos/imports', $problem->message);
    }

    public function testEveryFileThatWaitsIsMoved(): void
    {
        $takeout = new WaitingTakeout(['a' => 'one.zip', 'b' => 'two.zip'], new DateTimeImmutable());
        $to = new TakeoutFolder('made', 'photos/imports/2027-01-20', '2027-01-20T15:00:00.000Z');

        $drive = $this->drive(static fn (): array => ['id' => 'x', 'parents' => ['takeout-id']]);

        self::assertNull($drive->move($takeout, $to));
        $moves = array_values(array_filter($this->asked, static fn (array $asked): bool => $asked[0] === 'PATCH'));
        self::assertSame(['/drive/v3/files/a', '/drive/v3/files/b'], array_column($moves, 1));
        self::assertSame(
            ['addParents' => 'made', 'removeParents' => 'takeout-id', 'fields' => 'id'],
            $moves[0][2],
        );
        self::assertSame('{}', $moves[0][3]);
    }

    public function testTheFilesOfAFolderAreCounted(): void
    {
        $folder = new TakeoutFolder('made', 'photos/imports/2027-01-20', '2027-01-20T15:00:00.000Z');
        $drive = $this->drive(static fn (): array => ['files' => [self::file('a', 'one.zip'), self::file('b', 'two')]]);

        self::assertSame(2, $drive->files($folder));
        self::assertStringContainsString("'made' in parents", self::text($this->asked[0][2], 'q'));
    }

    public function testEveryCallGivesAProblemWhenDriveFails(): void
    {
        $folder = new TakeoutFolder('made', 'photos/imports/2027-01-20', '2027-01-20T15:00:00.000Z');
        $takeout = new WaitingTakeout(['a' => 'one.zip'], new DateTimeImmutable());
        foreach ([[401, true], [503, false], [403, false]] as [$status, $ownerMustAct]) {
            $drive = $this->drive(static fn (): int => $status);
            foreach (
                [
                    $drive->waiting(), $drive->begun(null), $drive->begin('2027-01-20'),
                    $drive->move($takeout, $folder), $drive->files($folder),
                ] as $problem
            ) {
                self::assertInstanceOf(FetchProblem::class, $problem);
                self::assertSame($ownerMustAct, $problem->ownerMustAct);
            }
        }
    }

    public function testAnAnswerThatIsNoListIsAProblem(): void
    {
        foreach ([['other' => 1], ['files' => [['id' => 'a']]], ['files' => ['a']]] as $answer) {
            $problem = $this->drive(static fn (): array => $answer)->waiting();
            self::assertInstanceOf(FetchProblem::class, $problem);
            self::assertFalse($problem->ownerMustAct);
        }
    }

    public function testWithoutAGrantedConnectionTheOwnerMustAct(): void
    {
        $http = new MockHttpClient(new MockResponse(
            json_encode(['error' => 'not_granted']),
            ['http_code' => 403],
        ));
        $connections = new Connections($http, 'service-token', new TestClock(), 'http://connections:8080');
        $problem = new DriveTakeouts($http, $connections)->waiting();

        self::assertInstanceOf(FetchProblem::class, $problem);
        self::assertTrue($problem->ownerMustAct);
        self::assertStringContainsString('grant the Google Drive connection to sync', $problem->whatToDo);
    }

    /** @param Closure(string, string, array<array-key, mixed>): (array<string, mixed>|int) $answer what Drive answers, or its status */
    private function drive(Closure $answer): DriveTakeouts
    {
        $this->asked = [];
        $connections = new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode([
            'kind' => 'oauth2', 'accessToken' => 'made-up-token', 'expiresAt' => '2027-12-31T00:00:00.000Z',
            'scopes' => ['https://www.googleapis.com/auth/drive'],
        ])));
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($answer): MockResponse {
            parse_str(self::text(parse_url($url), 'query'), $query);
            $path = self::text(parse_url($url), 'path');
            $this->asked[] = [$method, $path, $query, self::text($options, 'body')];
            $headers = $options['headers'] ?? [];
            self::assertContains('Authorization: Bearer made-up-token', is_array($headers) ? $headers : []);
            $given = $answer($method, $path, $query);

            return is_int($given)
                ? new MockResponse('{}', ['http_code' => $given])
                : new MockResponse(json_encode($given));
        });

        return new DriveTakeouts(
            $http,
            new Connections($connections, 'service-token', new TestClock(), 'http://connections:8080'),
        );
    }

    private static function text(mixed $of, string $key): string
    {
        $value = is_array($of) ? $of[$key] ?? null : null;

        return is_string($value) ? $value : '';
    }

    /** @return array{id: string, name: string, createdTime: string} */
    private static function file(string $id, string $name, string $at = '2027-01-20T06:00:00.000Z'): array
    {
        return ['id' => $id, 'name' => $name, 'createdTime' => $at];
    }
}
