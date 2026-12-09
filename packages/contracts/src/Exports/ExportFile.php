<?php

namespace Booksmart\Contracts\Exports;

/**
 * A file a BookmarkExporter wrote: where it is and how it is offered for
 * download.
 */
final readonly class ExportFile
{
    /**
     * @param  string  $path  absolute path of the file; deleted once sent
     * @param  string  $fileName  the name the download is saved as, e.g. "booksmart-obsidian.zip"
     * @param  string  $mimeType  e.g. "application/zip"
     */
    public function __construct(
        public string $path,
        public string $fileName,
        public string $mimeType = 'application/octet-stream',
    ) {}
}
