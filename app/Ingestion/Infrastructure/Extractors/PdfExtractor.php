<?php

namespace App\Ingestion\Infrastructure\Extractors;

use App\Ingestion\Infrastructure\OriginalFiles;
use App\Ingestion\Infrastructure\Pdf\Poppler;
use Booksmart\Contracts\ContentType;
use Booksmart\Contracts\Http\FetchedResponse;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Http\ResponseTooLarge;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\ExtractedContent;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Booksmart\Contracts\Ingestion\ExtractionRequest;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * PDF Bookmarks: claims addresses ending in .pdf (the ArticleExtractor hands
 * over any other address that turns out to serve a PDF), extracts the text
 * and metadata with poppler and keeps the original file for the Workspace.
 */
final readonly class PdfExtractor implements ContentExtractor
{
    public function __construct(
        private GuardedHttpClient $http,
        private Poppler $poppler,
        private OriginalFiles $originals,
        private int $maxBytes,
    ) {}

    public function priority(): int
    {
        return 10;
    }

    /**
     * The largest PDF it downloads (config: booksmart.pdf.max_bytes).
     */
    public function maxBytes(): int
    {
        return $this->maxBytes;
    }

    public function claims(ExtractionRequest $request): bool
    {
        return str_ends_with(strtolower((string) parse_url($request->url, PHP_URL_PATH)), '.pdf');
    }

    public function extract(ExtractionRequest $request): ExtractedContent
    {
        try {
            $response = $this->http->get($request->url, $this->maxBytes);
        } catch (ResponseTooLarge $e) {
            throw new ExtractionFailed('The PDF is larger than the '.Number::fileSize($e->maxBytes).' limit.', previous: $e);
        }

        if (! self::isPdf($response)) {
            throw new ExtractionFailed('The address does not serve a PDF.');
        }

        return $this->fromResponse($request, $response);
    }

    /**
     * Whether the fetched body is a PDF file: it has the PDF signature and is
     * served as a PDF or as unspecified binary data.
     */
    public static function isPdf(FetchedResponse $response): bool
    {
        $mediaType = strtolower(trim(explode(';', $response->header('Content-Type') ?? '')[0]));

        return in_array($mediaType, ['application/pdf', 'application/x-pdf', 'application/octet-stream', 'binary/octet-stream', ''], true)
            && str_contains(substr($response->body, 0, 1024), '%PDF-');
    }

    /**
     * Extracts a PDF that has already been fetched.
     *
     * @throws ExtractionFailed when the PDF is over the size limit, cannot be read or has no text
     */
    public function fromResponse(ExtractionRequest $request, FetchedResponse $response): ExtractedContent
    {
        if (max(strlen($response->body), (int) $response->header('Content-Length')) > $this->maxBytes) {
            throw new ExtractionFailed('The PDF is larger than the '.Number::fileSize($this->maxBytes).' limit.');
        }
        $document = $this->poppler->read($response->body);
        $nameInUrl = $this->nameInUrl($response->url) ?? $this->nameInUrl($request->url);
        $title = $document->title ?? ($nameInUrl !== null ? $this->titleFromName($nameInUrl) : (string) parse_url($response->url, PHP_URL_HOST));

        $this->originals->put(
            workspaceId: $request->workspaceId,
            bookmarkId: $request->bookmarkId,
            contents: $response->body,
            filename: $nameInUrl ?? (Str::slug($title) ?: 'document').'.pdf',
            mediaType: 'application/pdf',
            pageCount: $document->pageCount,
        );

        return new ExtractedContent(
            contentType: ContentType::Pdf,
            title: $title,
            content: $document->text,
            author: $document->author,
            publishedAt: $document->createdAt,
        );
    }

    /**
     * The file name at the end of the URL's path, when it is a .pdf name.
     */
    private function nameInUrl(string $url): ?string
    {
        $name = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
        $name = (string) preg_replace('/[^\pL\pN._ -]+/u', '', $name);

        return str_ends_with(strtolower($name), '.pdf') && strlen($name) > 4 ? $name : null;
    }

    private function titleFromName(string $name): string
    {
        return trim((string) preg_replace('/[\s_-]+/', ' ', substr($name, 0, -4)));
    }
}
