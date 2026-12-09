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
    ) {}

    protected function step(): ProcessingStep
    {
        return ProcessingStep::Extracting;
    }

    protected function perform(BookmarkUnderProcessing $bookmark, ProcessingSteps $steps): void
    {
        $request = new ExtractionRequest($bookmark->id, $bookmark->workspaceId, $bookmark->url, $this->providedContents->find($bookmark->id));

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
}
