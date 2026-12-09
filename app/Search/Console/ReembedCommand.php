<?php

namespace App\Search\Console;

use App\Bookmarking\Application\ProcessingScope;
use App\Identity\Domain\WorkspaceId;
use App\Search\Application\EmbeddingModel;
use App\Search\Application\EmbeddingsUnavailable;
use App\Search\Infrastructure\SearchIndex;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;

/**
 * After the Instance Admin changes the embedding model (ADR-0004):
 * recomputes every Chunk and summary vector produced by another model, one
 * Bookmark at a time, with the Workspace's credentials. Vectors already made
 * by the configured model are left alone, so the command can be re-run.
 * The embedding calls are Usage of the Bookmark's "indexing" step.
 */
class ReembedCommand extends Command
{
    protected $signature = 'booksmart:reembed';

    protected $description = 'Recompute the Search vectors produced by an embedding model other than the configured one';

    public function handle(ConnectionInterface $db, EmbeddingModel $embeddings, SearchIndex $index): int
    {
        $model = $embeddings->name();
        $vectors = 0;
        $bookmarks = 0;
        $failed = 0;

        foreach ($this->staleBookmarks($db, $model) as $bookmark) {
            try {
                $vectors += ProcessingScope::run($bookmark->workspace_id, $bookmark->bookmark_id, 'indexing', fn () => $this->reembed($db, $embeddings, $index, $bookmark->workspace_id, $bookmark->bookmark_id, $model));
                $bookmarks++;
            } catch (EmbeddingsUnavailable $e) {
                $failed++;
                $this->components->warn("Bookmark {$bookmark->bookmark_id}: {$e->getMessage()}");
            }
        }

        $this->components->info("Re-embedded {$vectors} vectors of {$bookmarks} Bookmarks with [{$model}].");

        if ($failed > 0) {
            $this->components->error("{$failed} Bookmarks could not be re-embedded; run the command again once fixed.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return list<object{workspace_id: string, bookmark_id: string}>
     */
    private function staleBookmarks(ConnectionInterface $db, string $model): array
    {
        $chunks = $db->table('chunks')
            ->select(['workspace_id', 'bookmark_id'])
            ->whereRaw('embedding_model IS DISTINCT FROM ?', [$model]);

        /** @var list<object{workspace_id: string, bookmark_id: string}> */
        return $db->table('search_documents')
            ->select(['workspace_id', 'bookmark_id'])
            ->whereNotNull('summary_embedding')
            ->whereRaw('summary_embedding_model IS DISTINCT FROM ?', [$model])
            ->union($chunks)
            ->orderBy('bookmark_id')
            ->get()
            ->all();
    }

    /**
     * @return int the number of vectors recomputed
     *
     * @throws EmbeddingsUnavailable
     */
    private function reembed(ConnectionInterface $db, EmbeddingModel $embeddings, SearchIndex $index, string $workspaceId, string $bookmarkId, string $model): int
    {
        /** @var list<object{id: string, text: string}> $chunks */
        $chunks = $db->table('chunks')
            ->where('bookmark_id', $bookmarkId)
            ->whereRaw('embedding_model IS DISTINCT FROM ?', [$model])
            ->orderBy('position')
            ->get(['id', 'text'])
            ->all();

        /** @var object{title: ?string, summary: ?string}|null $document */
        $document = $db->table('search_documents')
            ->where('bookmark_id', $bookmarkId)
            ->whereNotNull('summary_embedding')
            ->whereRaw('summary_embedding_model IS DISTINCT FROM ?', [$model])
            ->first(['title', 'summary']);

        $inputs = array_map(fn (object $chunk) => $chunk->text, $chunks);

        if ($document !== null) {
            $inputs[] = SearchIndex::summaryText($document->title, $document->summary);
        }

        $vectors = $embeddings->embed(WorkspaceId::fromString($workspaceId), $inputs);

        $db->transaction(function () use ($chunks, $document, $vectors, $index, $bookmarkId, $model): void {
            foreach ($chunks as $position => $chunk) {
                $index->updateChunkEmbedding($chunk->id, $vectors[$position], $model);
            }

            if ($document !== null) {
                $index->updateSummaryEmbedding($bookmarkId, $vectors[count($chunks)], $model);
            }
        });

        return count($vectors);
    }
}
