<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Export;
use DateTimeZone;

/**
 * The data of a `sync.export.received` event (the README's "Events"): the export's id, its
 * source's name, which export it is (`ratings`, `watchlist`), the file's id and path in files, its
 * rows, and when it came.
 */
final readonly class ExportReceived
{
    /** @return array<string, mixed> */
    public static function data(Export $export): array
    {
        return [
            'id' => $export->id,
            'source' => $export->source->asString(),
            'export' => $export->name,
            'fileId' => $export->file->id,
            'path' => $export->file->path,
            'rows' => $export->rows,
            'receivedAt' => $export->receivedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
        ];
    }
}
