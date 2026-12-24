<?php

declare(strict_types=1);

namespace App\Infrastructure\Embedder;

use App\Domain\Edition\Embedder;
use App\Domain\Edition\Meaning;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The platform's embedder over HTTP (personal-hub contract/embedder.md): `POST /embed` with
 * `{"role": "passage", "texts": [...]}` gives `{"model": "<version>", "vectors": [[...], ...]}`. Anything else counts
 * as no answer.
 */
final readonly class HttpEmbedder implements Embedder
{
    private const float SECONDS = 30.0;

    /** @param string|null $url null: this hub has none, so it never answers */
    public function __construct(private HttpClientInterface $http, private ?string $url)
    {
    }

    public function meanings(array $texts): ?array
    {
        if ($this->url === null) {
            return null;
        }
        try {
            $answer = $this->http->request('POST', rtrim($this->url, '/') . '/embed', [
                'json' => ['role' => 'passage', 'texts' => $texts],
                'timeout' => self::SECONDS,
                'max_duration' => self::SECONDS,
            ])->toArray();
        } catch (ExceptionInterface) {
            return null;
        }
        $model = $answer['model'] ?? null;
        $vectors = is_array($answer['vectors'] ?? null) ? $answer['vectors'] : [];
        if (!is_string($model) || $model === '' || count($vectors) !== count($texts)) {
            return null;
        }
        $meanings = [];
        foreach ($vectors as $vector) {
            $direction = array_values(array_map(
                floatval(...),
                array_filter(
                    is_array($vector) ? $vector : [],
                    static fn (mixed $number): bool => is_float($number) || is_int($number),
                ),
            ));
            if ($direction === []) {
                return null;
            }
            $meanings[] = new Meaning($model, $direction);
        }

        return $meanings;
    }
}
