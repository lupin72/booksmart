<?php

namespace App\Ingestion\Infrastructure\Pdf;

use DateTimeImmutable;

/**
 * The text and metadata read from a PDF file.
 */
final readonly class PdfDocument
{
    public function __construct(
        public string $text,
        public ?string $title,
        public ?string $author,
        public ?DateTimeImmutable $createdAt,
        public ?int $pageCount,
    ) {}
}
