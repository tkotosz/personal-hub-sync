<?php

declare(strict_types=1);

namespace App\Infrastructure\Files;

use App\Domain\Files;
use App\Domain\SavedFile;
use JsonException;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The hub's files service over its internal HTTP API (personal-hub `contract/files.md`), as sync
 * with its service token: it writes its own folder, `sync/`.
 */
final readonly class HttpFiles implements Files
{
    public function __construct(
        private HttpClientInterface $http,
        private string $serviceToken,
        private string $baseUrl,
    ) {
    }

    public function save(string $path, string $bytes, string $mediaType): SavedFile
    {
        try {
            $response = $this->http->request('PUT', $this->url($path), [
                'headers' => ['Authorization' => "Bearer $this->serviceToken", 'Content-Type' => $mediaType],
                'body' => $bytes,
                'timeout' => 120,
            ]);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException("files did not answer for $path", 0, $exception);
        }
        if ($status !== 200 && $status !== 201) {
            throw new RuntimeException("files answered $status for $path");
        }
        try {
            $file = json_decode($content, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("files answered no JSON for $path", 0, $exception);
        }
        $id = is_array($file) && is_string($file['id'] ?? null) ? $file['id'] : '';
        $saved = is_array($file) && is_string($file['path'] ?? null) ? $file['path'] : $path;
        if ($id === '' || $saved === '') {
            throw new RuntimeException("files answered no id for $path");
        }

        return new SavedFile($id, $saved);
    }

    private function url(string $path): string
    {
        $segments = array_map(rawurlencode(...), explode('/', trim($path, '/')));

        return rtrim($this->baseUrl, '/') . '/files/' . implode('/', $segments);
    }
}
