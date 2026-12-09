<?php

namespace App\Ingestion\Infrastructure\Pdf;

use Booksmart\Contracts\Ingestion\ExtractionFailed;
use DateTimeImmutable;
use Exception;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\Factory as Process;

/**
 * Reads a PDF with poppler-utils: pdfinfo for its metadata, pdftotext for
 * its text. The file only lives in a temporary file while it is read.
 */
final readonly class Poppler
{
    public function __construct(
        private Process $process,
        private int $timeout,
        private int $maxPages,
    ) {}

    /**
     * @throws ExtractionFailed when the PDF cannot be read or has no text
     */
    public function read(string $pdf): PdfDocument
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'booksmart-pdf-');

        try {
            file_put_contents($path, $pdf);

            $info = $this->info($this->run(['pdfinfo', '-isodates', '-enc', 'UTF-8', $path]));
            $text = $this->normaliseText($this->run(['pdftotext', '-enc', 'UTF-8', '-l', (string) $this->maxPages, $path, '-']));
        } finally {
            @unlink($path);
        }

        if ($text === '') {
            throw new ExtractionFailed('The PDF has no text to read (it may be a scanned document).');
        }

        $pages = $info['Pages'] ?? '';

        return new PdfDocument(
            text: $text,
            title: $info['Title'] ?? null,
            author: $info['Author'] ?? null,
            createdAt: $this->date($info['CreationDate'] ?? null),
            pageCount: ctype_digit($pages) ? (int) $pages : null,
        );
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): string
    {
        try {
            $result = $this->process->timeout($this->timeout)->run($command);
        } catch (ProcessTimedOutException) {
            throw new ExtractionFailed('Reading the PDF took too long.');
        }

        if ($result->failed()) {
            throw new ExtractionFailed('The PDF could not be read (it may be damaged or password-protected).');
        }

        return $result->output();
    }

    /**
     * pdfinfo prints one "Key: value" pair per line.
     *
     * @return array<string, string> the non-empty values
     */
    private function info(string $output): array
    {
        $info = [];

        foreach (explode("\n", $output) as $line) {
            if (preg_match('/^\s*([^:]+?):\s*(.*?)\s*$/u', $line, $matches) === 1 && $matches[2] !== '') {
                $info[$matches[1]] = $matches[2];
            }
        }

        return $info;
    }

    /**
     * pdftotext ends every page with a form feed: pages become paragraphs.
     */
    private function normaliseText(string $text): string
    {
        $pages = [];

        foreach (explode("\f", $text) as $page) {
            $lines = array_map(fn (string $line) => trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $line)), explode("\n", $page));
            $page = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));

            if ($page !== '') {
                $pages[] = $page;
            }
        }

        return implode("\n\n", $pages);
    }

    private function date(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }
}
