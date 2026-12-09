<?php

namespace Booksmart\Plugins\Social;

use Booksmart\Contracts\Sources\SourceFile;
use ZipArchive;

/**
 * The files of a data archive a Source reads: from the archive's ZIP (read
 * in place, nothing is extracted to disk), or the one file uploaded alone.
 */
final readonly class ArchiveFiles
{
    /**
     * A ZIP holding more files is not a data archive a Member can upload.
     */
    private const int MAX_ZIP_ENTRIES = 100_000;

    /**
     * A file read from an archive may not be larger than this once uncompressed.
     */
    private const int MAX_FILE_BYTES = 256 * 1024 * 1024;

    /**
     * The contents of the files whose name (without folders) matches the
     * pattern, in path order. Null when the upload is a ZIP without any.
     *
     * @return ?array<string, string> file name => contents
     */
    public static function matching(SourceFile $file, string $namePattern): ?array
    {
        $start = (string) @file_get_contents($file->path, false, null, 0, 4);

        if ($start !== "PK\x03\x04") {
            if (filesize($file->path) > self::MAX_FILE_BYTES) {
                return null;
            }

            return [$file->name => (string) @file_get_contents($file->path)];
        }

        $zip = new ZipArchive;

        if ($zip->open($file->path, ZipArchive::RDONLY) !== true || $zip->count() > self::MAX_ZIP_ENTRIES) {
            return null;
        }

        try {
            $contents = [];

            for ($index = 0; $index < $zip->count(); $index++) {
                $stat = $zip->statIndex($index);

                if ($stat === false || str_starts_with($stat['name'], '__MACOSX/') || preg_match($namePattern, basename($stat['name'])) !== 1) {
                    continue;
                }

                if ($stat['size'] > self::MAX_FILE_BYTES) {
                    return null;
                }

                $content = $zip->getFromIndex($index);

                if ($content !== false) {
                    $contents[$stat['name']] = $content;
                }
            }
        } finally {
            $zip->close();
        }

        ksort($contents);

        return $contents === [] ? null : $contents;
    }
}
