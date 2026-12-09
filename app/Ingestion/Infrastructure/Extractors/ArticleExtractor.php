<?php

namespace App\Ingestion\Infrastructure\Extractors;

use App\Ingestion\Infrastructure\ProvidedContents;
use Booksmart\Contracts\ContentType;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Http\ResponseTooLarge;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\ExtractedContent;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Booksmart\Contracts\Ingestion\ExtractionRequest;
use DateTimeImmutable;
use Dom\HTMLDocument;
use Exception;
use fivefilters\Readability\Configuration;
use fivefilters\Readability\ParseException;
use fivefilters\Readability\Readability;
use Illuminate\Support\Number;
use ValueError;

/**
 * The generic extractor: fetches the page and reduces it to its readable
 * text and metadata with Readability. Lowest priority, claims every URL, so
 * any more specific extractor (PDF, video, a Plugin's site) goes first. An
 * address that turns out to serve a PDF is handed to the PdfExtractor.
 * A Bookmark captured with Provided Content is read from it, never fetched.
 */
final readonly class ArticleExtractor implements ContentExtractor
{
    /** Shorter text is navigation or an error page, not an article. */
    private const int MIN_TEXT_LENGTH = 100;

    public function __construct(private GuardedHttpClient $http, private PdfExtractor $pdfs, private ProvidedContents $providedContents) {}

    public function priority(): int
    {
        return 0;
    }

    public function claims(ExtractionRequest $request): bool
    {
        return true;
    }

    public function extract(ExtractionRequest $request): ExtractedContent
    {
        $provided = $this->providedContents->find($request->bookmarkId);

        if ($provided !== null) {
            return $this->article($provided, 'text/html; charset=utf-8', $request->url);
        }

        // The address may serve a PDF, whose size limit is its own: fetch up to
        // the larger limit, then hold each kind of response to its limit.
        $pageMaxBytes = config()->integer('booksmart.fetch.max_bytes');
        $response = $this->http->get($request->url, max($pageMaxBytes, $this->pdfs->maxBytes()));

        if (PdfExtractor::isPdf($response)) {
            return $this->pdfs->fromResponse($request, $response);
        }

        if (strlen($response->body) > $pageMaxBytes) {
            throw new ResponseTooLarge('The page is larger than the '.Number::fileSize($pageMaxBytes).' limit.', $pageMaxBytes);
        }

        $mediaType = strtolower(trim(explode(';', $response->header('Content-Type') ?? 'text/html')[0]));

        if (! in_array($mediaType, ['text/html', 'application/xhtml+xml'], true)) {
            throw new ExtractionFailed("The address is not a web page (it serves {$mediaType}).");
        }

        return $this->article($response->body, $response->header('Content-Type'), $response->url);
    }

    private function article(string $html, ?string $contentType, string $url): ExtractedContent
    {
        try {
            $article = new Readability(new Configuration(fixRelativeURLs: true, originalURL: $url))
                ->parse($this->document($html, $contentType));
        } catch (ParseException) {
            throw new ExtractionFailed('The page is empty or too large to read.');
        }

        $text = $this->normaliseText((string) $article->textContent);

        if (! $article->hasContent() || mb_strlen($text) < self::MIN_TEXT_LENGTH) {
            throw new ExtractionFailed('No readable text was found on the page.');
        }

        return new ExtractedContent(
            contentType: ContentType::Article,
            title: trim($article->title) !== '' ? trim($article->title) : (string) parse_url($url, PHP_URL_HOST),
            content: $text,
            author: $this->nonEmpty($article->byline),
            publishedAt: $this->date($article->publishedTime),
            language: $this->language($article->lang),
            imageUrl: $article->image !== null && preg_match('#^https?://#i', $article->image) === 1 ? $article->image : null,
        );
    }

    private function document(string $html, ?string $contentType): HTMLDocument
    {
        $charset = preg_match('/charset=["\']?([\w-]+)/i', (string) $contentType, $matches) === 1 ? $matches[1] : null;

        try {
            return HTMLDocument::createFromString($html, LIBXML_NOERROR, $charset);
        } catch (ValueError) {
            return HTMLDocument::createFromString($html, LIBXML_NOERROR);
        }
    }

    private function normaliseText(string $text): string
    {
        $lines = array_map(fn (string $line) => trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $line)), explode("\n", $text));

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    private function nonEmpty(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }

    private function date(?string $value): ?DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }

    private function language(?string $lang): ?string
    {
        return $lang !== null && preg_match('/^([a-z]{2,3})\b/i', trim($lang), $matches) === 1 ? strtolower($matches[1]) : null;
    }
}
