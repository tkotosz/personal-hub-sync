<?php

declare(strict_types=1);

namespace App\Infrastructure\Takeout;

use App\Domain\FetchProblem;
use App\Domain\TakeoutFolder;
use App\Domain\Takeouts;
use App\Domain\WaitingTakeout;
use DateTimeZone;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Safe\DateTimeImmutable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The Takeouts through Google Drive's API, with the `google-drive` connection granted to sync. It
 * reads the folders named `Takeout` right below My Drive, and moves their files into the hub's
 * folder (`personal-hub/photos/imports/`), which the files service sees at its next look at Drive.
 * It opens, copies and deletes nothing. The folders it makes carry a property of this app, by which
 * it finds them again.
 */
final readonly class DriveTakeouts implements Takeouts
{
    private const string API = 'https://www.googleapis.com/drive/v3/files';
    private const string PROVIDER = 'google-drive';
    private const string FOLDER = 'application/vnd.google-apps.folder';
    private const array INTO = ['personal-hub', 'photos', 'imports'];
    private const array MARK = ['hubTakeout' => 'sync'];

    public function __construct(private HttpClientInterface $http, private Connections $connections)
    {
    }

    public function waiting(): WaitingTakeout|FetchProblem|null
    {
        try {
            $files = [];
            $newest = '';
            foreach ($this->list(self::folderNamed('Takeout', 'root')) as $folder) {
                $inside = $this->list("'{$folder['id']}' in parents and mimeType != '" . self::FOLDER . "'");
                foreach ($inside as $file) {
                    $files[$file['id']] = $file['name'];
                    $newest = max($newest, $file['createdTime']);
                }
            }

            return $files === []
                ? null
                : new WaitingTakeout($files, new DateTimeImmutable($newest, new DateTimeZone('UTC')));
        } catch (DriveFailure $failure) {
            return $failure->problem;
        }
    }

    public function begun(?string $after): TakeoutFolder|FetchProblem|null
    {
        try {
            $folders = $this->list(
                "mimeType = '" . self::FOLDER . "' and appProperties has { key='hubTakeout' and value='sync' }"
                . ($after === null ? '' : " and createdTime > '$after'"),
            );
            $newest = null;
            foreach ($folders as $folder) {
                if (
                    ($after === null || $folder['createdTime'] > $after)
                    && ($newest === null || $folder['createdTime'] > $newest['createdTime'])
                ) {
                    $newest = $folder;
                }
            }

            return $newest === null ? null : self::folder($newest);
        } catch (DriveFailure $failure) {
            return $failure->problem;
        }
    }

    public function begin(string $name): TakeoutFolder|FetchProblem
    {
        try {
            $parent = 'root';
            foreach (self::INTO as $step) {
                $parent = $this->list(self::folderNamed($step, $parent))[0]['id'] ?? throw new DriveFailure(
                    new FetchProblem(
                        'The hub\'s folder ' . implode('/', self::INTO) . ' is not in Google Drive',
                        'Make the folder photos/imports in Files, then use Fetch now.',
                        true,
                    ),
                );
            }

            return self::folder(self::file($this->call('POST', '', ['fields' => 'id,name,createdTime'], [
                'name' => $name,
                'mimeType' => self::FOLDER,
                'parents' => [$parent],
                'appProperties' => self::MARK,
            ])));
        } catch (DriveFailure $failure) {
            return $failure->problem;
        }
    }

    public function move(WaitingTakeout $takeout, TakeoutFolder $to): ?FetchProblem
    {
        try {
            foreach (array_keys($takeout->files) as $id) {
                $parents = $this->call('GET', "/$id", ['fields' => 'parents'])['parents'] ?? [];
                $from = implode(',', array_filter(is_array($parents) ? $parents : [], is_string(...)));
                $this->call('PATCH', "/$id", [
                    'addParents' => $to->id, 'removeParents' => $from, 'fields' => 'id',
                ], []);
            }

            return null;
        } catch (DriveFailure $failure) {
            return $failure->problem;
        }
    }

    public function files(TakeoutFolder $folder): int|FetchProblem
    {
        try {
            return count($this->list("'$folder->id' in parents"));
        } catch (DriveFailure $failure) {
            return $failure->problem;
        }
    }

    private static function folderNamed(string $name, string $parent): string
    {
        return "name = '$name' and '$parent' in parents and mimeType = '" . self::FOLDER . "'";
    }

    /** @param array{id: non-empty-string, name: non-empty-string, createdTime: non-empty-string} $file */
    private static function folder(array $file): TakeoutFolder
    {
        return new TakeoutFolder($file['id'], "photos/imports/{$file['name']}", $file['createdTime']);
    }

    /**
     * Everything a search finds that is not in the trash.
     *
     * @return list<array{id: non-empty-string, name: non-empty-string, createdTime: non-empty-string}>
     */
    private function list(string $search): array
    {
        $files = [];
        $page = null;
        do {
            $answer = $this->call('GET', '', array_filter([
                'q' => "$search and trashed = false",
                'fields' => 'nextPageToken,files(id,name,createdTime)',
                'pageSize' => 1000,
                'pageToken' => $page,
            ], static fn (mixed $value): bool => $value !== null));
            foreach (is_array($answer['files'] ?? null) ? $answer['files'] : throw self::unusable() as $file) {
                $files[] = self::file($file);
            }
            $page = is_string($answer['nextPageToken'] ?? null) ? $answer['nextPageToken'] : null;
        } while ($page !== null);

        return $files;
    }

    /** @return array{id: non-empty-string, name: non-empty-string, createdTime: non-empty-string} */
    private static function file(mixed $file): array
    {
        $texts = [];
        foreach (['id', 'name', 'createdTime'] as $field) {
            $value = is_array($file) ? $file[$field] ?? null : null;
            $texts[$field] = is_string($value) && $value !== '' ? $value : throw self::unusable();
        }

        return $texts;
    }

    /**
     * @param array<string, string|int> $query
     * @param array<string, mixed>|null $json
     * @return array<array-key, mixed>
     */
    private function call(string $method, string $path, array $query, ?array $json = null): array
    {
        try {
            $token = $this->connections->credential(self::PROVIDER)->accessToken ?? '';
        } catch (NoCredential $missing) {
            throw self::refused("no Google Drive connection for sync ($missing->reason)");
        } catch (ConnectionsUnavailable) {
            throw self::passing('connections did not answer');
        }
        try {
            $response = $this->http->request($method, self::API . $path, [
                'auth_bearer' => $token,
                'query' => $query,
                'timeout' => 60,
                ...($json === null ? [] : ['json' => (object) $json]),
            ]);
            $status = $response->getStatusCode();
            if ($status === 200) {
                return $response->toArray(false);
            }
        } catch (ExceptionInterface) {
            throw self::passing('Google Drive gave no usable answer');
        }
        throw $status === 401 ? self::refused('Google Drive refused the login') : self::passing(
            "Google Drive answered HTTP $status",
        );
    }

    private static function refused(string $why): DriveFailure
    {
        return new DriveFailure(new FetchProblem(
            "Takeouts cannot be fetched: $why",
            'On the Connections screen, grant the Google Drive connection to sync (or connect it again).',
            true,
        ));
    }

    private static function passing(string $what): DriveFailure
    {
        return new DriveFailure(new FetchProblem($what, 'Nothing, if it passes: the next fetch tries again.'));
    }

    private static function unusable(): DriveFailure
    {
        return self::passing('Google Drive gave no usable answer');
    }
}
