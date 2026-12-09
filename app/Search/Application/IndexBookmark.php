<?php

namespace App\Search\Application;

use App\Bookmarking\Application\BookmarkUnderProcessing;
use App\Bookmarking\Application\ProcessingStepFailed;
use App\Bookmarking\Application\ProcessingStepListener;
use App\Bookmarking\Application\ProcessingSteps;
use App\Bookmarking\Domain\ProcessingStep;
use App\Bookmarking\Read\Notes;
use App\Enrichment\Read\Digests;
use App\Identity\Domain\WorkspaceId;
use App\Ingestion\Read\Contents;
use App\Search\Domain\Chunking;
use App\Search\Infrastructure\SearchIndex;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * The Indexing step, started by BookmarkEnriched (ADR-0008): splits the
 * Content into Chunks, embeds each Chunk and the summary with the
 * installation's embedding model and replaces the Bookmark's Search index.
 * Runs inside the step's ProcessingScope, so the embedding calls are Usage
 * of the "indexing" step. When it completes the Bookmark is Ready.
 */
final class IndexBookmark extends ProcessingStepListener
{
    public function __construct(
        private readonly Contents $contents,
        private readonly Digests $digests,
        private readonly EmbeddingModel $embeddings,
        private readonly SearchIndex $index,
        private readonly Config $config,
        private readonly Notes $notes,
    ) {}

    protected function step(): ProcessingStep
    {
        return ProcessingStep::Indexing;
    }

    protected function perform(BookmarkUnderProcessing $bookmark, ProcessingSteps $steps): void
    {
        $workspaceId = WorkspaceId::fromString($bookmark->workspaceId);
        $chunks = (new Chunking($this->config->integer('booksmart.search.chunk_tokens')))
            ->split($this->contents->find($workspaceId, $bookmark->id) ?? '');
        $summary = $this->digests->find($workspaceId, $bookmark->id)?->summary;
        $summaryText = SearchIndex::summaryText($bookmark->title, $summary);

        try {
            $vectors = $this->embeddings->embed($workspaceId, $summaryText === '' ? $chunks : [...$chunks, $summaryText]);
        } catch (EmbeddingsUnavailable $e) {
            throw new ProcessingStepFailed($e->getMessage());
        }

        $this->index->replace(
            workspaceId: $bookmark->workspaceId,
            bookmarkId: $bookmark->id,
            url: $bookmark->url,
            title: $bookmark->title,
            summary: $summary,
            summaryEmbedding: $summaryText === '' ? null : $vectors[count($chunks)],
            chunks: array_map(fn (string $text, int $position) => ['text' => $text, 'embedding' => $vectors[$position]], $chunks, array_keys($chunks)),
            model: $this->embeddings->name(),
            note: $this->notes->find($workspaceId, $bookmark->id),
        );

        $steps->completeIndexing($bookmark->id);
    }
}
