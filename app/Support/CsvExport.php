<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a query out as CSV.
 *
 * The point is memory: rows are pulled in batches and written to the output
 * stream as they arrive, so the result set is never held in full. Exporting a
 * hundred thousand rows costs about what exporting ten does.
 */
class CsvExport
{
    /** Rows fetched per round trip. */
    protected const CHUNK = 500;

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  array<int, string>  $headings
     * @param  Closure(mixed): array<int, string|int|float|null>  $row
     */
    public static function stream(string $filename, array $headings, Builder $query, Closure $row): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $headings, $row) {
            $handle = fopen('php://output', 'w');

            // Excel reads a file as the system codepage unless it sees a BOM,
            // which mangles any non-ASCII company name.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, $headings);

            // lazy() pages through the query rather than hydrating everything,
            // and eager loads apply per batch, so relations do not accumulate.
            foreach ($query->lazy(self::CHUNK)->chunk(self::CHUNK) as $batch) {
                foreach ($batch as $record) {
                    fputcsv($handle, $row($record));
                }

                // Push each batch to the client instead of letting PHP hold it.
                if (ob_get_level() > 0) {
                    ob_flush();
                }

                flush();
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * A filename carrying the date the export was taken.
     */
    public static function filename(string $prefix): string
    {
        return $prefix.'-'.now()->format('Y-m-d').'.csv';
    }
}
