<?php

namespace App\Ingestion\Read;

use JsonSerializable;

final readonly class OriginalFile implements JsonSerializable
{
    public function __construct(
        public string $filename,
        public string $mediaType,
        public int $sizeBytes,
        public ?int $pageCount,
        public string $disk,
        public string $path,
    ) {}

    /**
     * What the detail page shows; where the file is stored stays on the server.
     *
     * @return array{filename: string, mediaType: string, sizeBytes: int, pageCount: ?int}
     */
    public function jsonSerialize(): array
    {
        return [
            'filename' => $this->filename,
            'mediaType' => $this->mediaType,
            'sizeBytes' => $this->sizeBytes,
            'pageCount' => $this->pageCount,
        ];
    }
}
