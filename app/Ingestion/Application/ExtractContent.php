<?php

namespace App\Ingestion\Application;

use App\Bookmarking\Application\BookmarkUnderProcessing;
use App\Bookmarking\Application\ProcessingStepFailed;
use App\Bookmarking\Application\ProcessingStepListener;
use App\Bookmarking\Application\ProcessingSteps;
use App\Bookmarking\Domain\BookmarkMetadata;
use App\Bookmarking\Domain\ProcessingStep;
use App\Ingestion\Infrastructure\ContentStore;
use App\Ingestion\Infrastructure\ProvidedContents;
use Booksmart\Contracts\Http\FetchFailed;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Booksmart\Contracts\Ingestion\ExtractionRequest;

/**
 * The Extraction step, started by BookmarkCaptured: the first ContentExtractor
 * that claims the URL turns it into Content and metadata. Started again by
 * TranscriptReady when a recording's chunked transcription is done.
 */
final class ExtractContent extends ProcessingStepListener
{
    public function __construct(
        private readonly ContentExtractors $extractors,
        private readonly ContentStore $contents,
        private readonly ProvidedContents $providedContents,
        private readonly GuardedHttpClient $http,
    ) {}

    protected function step(): ProcessingStep
    {
        return ProcessingStep::Extracting;
    }

    protected function perform(BookmarkUnderProcessing $bookmark, ProcessingSteps $steps): void
    {
        $providedContent = $this->providedContents->find($bookmark->id);

        if ($providedContent === null) {
            $this->followRedirects($bookmark, $steps);
        }

        $request = new ExtractionRequest($bookmark->id, $bookmark->workspaceId, $bookmark->url, $providedContent);

        try {
            $extracted = $this->extractors->for($request)->extract($request);
        } catch (ExtractionContinuesInBackground) {
            return; // the step runs again when the background work is done
        } catch (ExtractionFailed|FetchFailed $e) {
            throw new ProcessingStepFailed($e->getMessage(), previous: $e);
        }

        $this->contents->put($bookmark->workspaceId, $bookmark->id, $extracted->content);

        $steps->completeExtraction($bookmark->id, new BookmarkMetadata(
            contentType: $extracted->contentType,
            title: $extracted->title,
            author: $extracted->author,
            publishedAt: $extracted->publishedAt,
            language: $extracted->language,
            imageUrl: $extracted->imageUrl,
        ));
    }

    /**
     * Capture does no network I/O, so short links, http → https and moved
     * pages are resolved here: the Bookmark takes the Canonical URL of the
     * page its URL leads to. When the redirects cannot be followed, the
     * extractor's own fetch reports the problem.
     *
     * @throws ProcessingStepFailed when that page is already another Bookmark of the Workspace
     */
    private function followRedirects(BookmarkUnderProcessing $bookmark, ProcessingSteps $steps): void
    {
        try {
            $finalUrl = $this->http->finalUrl($bookmark->url);
        } catch (FetchFailed) {
            return;
        }

        $steps->followRedirect($bookmark->id, $finalUrl);
    }
}
