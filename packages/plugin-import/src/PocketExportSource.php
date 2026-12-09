<?php

namespace Booksmart\Plugins\Import;

use Booksmart\Contracts\Sources\BookmarkSource;
use Booksmart\Contracts\Sources\SourceEntry;
use Booksmart\Contracts\Sources\SourceFile;
use Booksmart\Contracts\Sources\SourceUnreadable;
use Dom\HTMLDocument;
use Generator;
use ZipArchive;

/**
 * A Pocket export, in any of the forms Pocket gave out:
 *
 * - the ZIP of CSV files (`part_000000.csv`...) of 2024-2025, or one of those
 *   CSV files: columns `title,url,time_added,tags,status` (some exports add
 *   `cursor`), read by name; `tags` separated by `|`; `status` is `unread`
 *   or `archive` (read);
 * - the older `ril_export.html`: an "Unread" and a "Read Archive" list of
 *   links whose `tags` attribute is comma-separated.
 */
final readonly class PocketExportSource implements BookmarkSource
{
    /**
     * A ZIP holding more files, or more uncompressed bytes, is not a Pocket export.
     */
    private const int MAX_ZIP_ENTRIES = 1000;

    private const int MAX_UNCOMPRESSED_BYTES = 512 * 1024 * 1024;

    public function id(): string
    {
        return 'pocket';
    }

    public function name(): string
    {
        return 'Pocket export (.zip, .csv or .html)';
    }

    public function entries(SourceFile $file): iterable
    {
        $start = ltrim((string) @file_get_contents($file->path, false, null, 0, 4096), "\xEF\xBB\xBF \t\r\n");

        if (str_starts_with($start, "PK\x03\x04")) {
            return $this->fromZip($file);
        }

        if (self::isCsvHeader(strtok($start, "\r\n") ?: '')) {
            $handle = fopen($file->path, 'r');

            if ($handle === false) {
                throw $this->unreadable($file);
            }

            return $this->fromCsv($handle, close: true);
        }

        if (stripos($start, '<title>Pocket Export</title>') !== false) {
            return $this->fromHtml($file);
        }

        throw $this->unreadable($file);
    }

    /**
     * @return Generator<SourceEntry>
     */
    private function fromZip(SourceFile $file): Generator
    {
        $zip = new ZipArchive;

        if ($zip->open($file->path, ZipArchive::RDONLY) !== true) {
            throw $this->unreadable($file);
        }

        try {
            $csvFiles = $this->csvFilesIn($zip, $file);

            foreach ($csvFiles as $name) {
                $stream = $zip->getStream($name);

                if ($stream === false) {
                    throw $this->unreadable($file);
                }

                yield from $this->fromCsv($stream, close: true);
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * The CSV files of the ZIP, in name order. They are read straight from
     * the archive: nothing is extracted to disk.
     *
     * @return list<string>
     */
    private function csvFilesIn(ZipArchive $zip, SourceFile $file): array
    {
        if ($zip->count() > self::MAX_ZIP_ENTRIES) {
            throw $this->unreadable($file);
        }

        $names = [];
        $bytes = 0;

        for ($index = 0; $index < $zip->count(); $index++) {
            $stat = $zip->statIndex($index);

            if ($stat === false) {
                continue;
            }

            $bytes += $stat['size'];
            $basename = basename($stat['name']);

            if (str_ends_with(strtolower($basename), '.csv') && ! str_starts_with($basename, '.') && ! str_starts_with($stat['name'], '__MACOSX/')) {
                $names[] = $stat['name'];
            }
        }

        if ($names === [] || $bytes > self::MAX_UNCOMPRESSED_BYTES) {
            throw $this->unreadable($file);
        }

        sort($names);

        return $names;
    }

    /**
     * @param  resource  $handle
     * @return Generator<SourceEntry>
     */
    private function fromCsv($handle, bool $close): Generator
    {
        try {
            $header = fgetcsv($handle, escape: '');

            if ($header === false || ! self::isCsvHeader(implode(',', array_map(strval(...), $header)))) {
                return;
            }

            $columns = array_flip(array_map(fn (?string $name) => strtolower(trim((string) $name, "\xEF\xBB\xBF \t")), $header));

            while (($row = fgetcsv($handle, escape: '')) !== false) {
                $url = trim((string) ($row[$columns['url']] ?? ''));

                if ($url === '') {
                    continue;
                }

                $tags = isset($columns['tags']) ? (string) ($row[$columns['tags']] ?? '') : '';
                $status = isset($columns['status']) ? strtolower(trim((string) ($row[$columns['status']] ?? ''))) : '';

                yield new SourceEntry($url, self::tags($tags, '/[|,]/'), match ($status) {
                    'archive' => true,
                    'unread' => false,
                    default => null,
                });
            }
        } finally {
            if ($close) {
                fclose($handle);
            }
        }
    }

    /**
     * @return Generator<SourceEntry>
     */
    private function fromHtml(SourceFile $file): Generator
    {
        $document = HTMLDocument::createFromFile($file->path, LIBXML_NOERROR, 'UTF-8');
        $read = null;

        foreach ($document->querySelectorAll('h1, a[href]') as $element) {
            if ($element->localName === 'h1') {
                $read = stripos((string) $element->textContent, 'read archive') !== false;

                continue;
            }

            $url = trim((string) $element->getAttribute('href'));

            if ($url !== '') {
                yield new SourceEntry($url, self::tags((string) $element->getAttribute('tags'), '/,/'), $read);
            }
        }
    }

    private static function isCsvHeader(string $line): bool
    {
        $columns = array_map(fn (string $name) => strtolower(trim($name, "\xEF\xBB\xBF \t\"")), explode(',', $line));

        return in_array('url', $columns, true) && in_array('title', $columns, true);
    }

    /**
     * @param  non-empty-string  $separator
     * @return list<string>
     */
    private static function tags(string $tags, string $separator): array
    {
        $names = preg_split($separator, $tags) ?: [];

        return array_values(array_filter(array_map(trim(...), $names), fn (string $tag) => $tag !== ''));
    }

    private function unreadable(SourceFile $file): SourceUnreadable
    {
        return new SourceUnreadable("{$file->name} is not a Pocket export (the .zip file Pocket gave you, one of its .csv files, or ril_export.html).");
    }
}
