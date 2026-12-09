<?php

namespace App\Search\Read;

use App\Identity\Domain\WorkspaceId;
use App\Search\Application\EmbeddingModel;
use App\Search\Domain\RankFusion;
use App\Search\Infrastructure\SearchIndex;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Search (ADR-0008): finds a Workspace's Bookmarks by meaning (vector
 * similarity of the query to Chunk and summary embeddings) and by exact
 * words (Postgres full-text over titles, summaries and Chunks), merges the
 * two rankings with reciprocal-rank fusion and returns each Bookmark with
 * its best matching Chunk. Only vectors of the current embedding model are
 * compared, and only those at least booksmart.search.min_similarity close
 * to the query count as a match by meaning. When the query cannot be embedded, Search uses words only.
 */
final readonly class SearchBookmarks
{
    /** Candidates taken from each ranking before fusion. */
    private const int CANDIDATES = 200;

    public function __construct(
        private ConnectionInterface $db,
        private EmbeddingModel $embeddings,
        private Config $config,
    ) {}

    /**
     * @param  (callable(list<string>): list<string>)|null  $narrow  keeps the Bookmark ids (best first) a filter allows, in order
     * @return list<SearchResult> best first
     */
    public function search(WorkspaceId $workspaceId, string $query, ?callable $narrow = null): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $semantic = $this->bySimilarity($workspaceId, $query);
        $lexical = $this->byWords($workspaceId, $query);

        /** @var list<string> $ranked */
        $ranked = array_keys(RankFusion::fuse([$semantic['bookmarks'], $lexical['bookmarks']]));

        $bookmarks = array_slice(
            $narrow === null ? $ranked : $narrow($ranked),
            0,
            max(1, $this->config->integer('booksmart.search.results')),
        );

        $bestChunks = $this->bestChunks(RankFusion::fuse([$semantic['chunks'], $lexical['chunks']]), $semantic['chunkBookmarks'] + $lexical['chunkBookmarks']);

        return $this->results($workspaceId, $bookmarks, $bestChunks);
    }

    /**
     * Rankings by vector similarity to the query, closest first.
     *
     * @return array{bookmarks: list<string>, chunks: list<string>, chunkBookmarks: array<string, string>}
     */
    private function bySimilarity(WorkspaceId $workspaceId, string $query): array
    {
        $none = ['bookmarks' => [], 'chunks' => [], 'chunkBookmarks' => []];

        try {
            $vector = SearchIndex::vector($this->embeddings->embed($workspaceId, [$query])[0]);
        } catch (Throwable $e) {
            Log::warning('Search could not embed the query; searching by words only.', ['exception' => $e]);

            return $none;
        }

        $model = $this->embeddings->name();

        /** @var array{0: list<object{id: string, bookmark_id: string, distance: float}>, 1: list<object{bookmark_id: string, distance: float}>} $rows */
        $rows = $this->db->transaction(function () use ($workspaceId, $vector, $model): array {
            // Keep scanning the HNSW index until enough rows of this Workspace are found (pgvector ≥ 0.8).
            $this->db->statement('SET LOCAL hnsw.iterative_scan = relaxed_order');

            $chunks = $this->db->table('chunks')
                ->select(['id', 'bookmark_id'])
                ->selectRaw('embedding <=> ?::vector AS distance', [$vector])
                ->where('workspace_id', $workspaceId->value)
                ->where('embedding_model', $model)
                ->orderByRaw('embedding <=> ?::vector', [$vector])
                ->limit(self::CANDIDATES)
                ->get()->all();

            $summaries = $this->db->table('search_documents')
                ->select(['bookmark_id'])
                ->selectRaw('summary_embedding <=> ?::vector AS distance', [$vector])
                ->where('workspace_id', $workspaceId->value)
                ->where('summary_embedding_model', $model)
                ->orderByRaw('summary_embedding <=> ?::vector', [$vector])
                ->limit(self::CANDIDATES)
                ->get()->all();

            return [$chunks, $summaries];
        });

        // Cosine distance is 1 - similarity: anything less similar than the
        // minimum is not a match by meaning, however few candidates there are.
        $maxDistance = 1 - $this->config->float('booksmart.search.min_similarity');
        [$chunks, $summaries] = array_map(
            fn (array $candidates) => array_values(array_filter($candidates, fn (object $row) => (float) $row->distance <= $maxDistance)),
            $rows,
        );
        usort($chunks, fn (object $a, object $b) => $a->distance <=> $b->distance);

        $candidates = [...$chunks, ...$summaries];
        usort($candidates, fn (object $a, object $b) => $a->distance <=> $b->distance);

        return [
            'bookmarks' => array_values(array_unique(array_map(fn (object $row) => $row->bookmark_id, $candidates))),
            'chunks' => array_map(fn (object $row) => $row->id, $chunks),
            'chunkBookmarks' => array_column($chunks, 'bookmark_id', 'id'),
        ];
    }

    /**
     * Rankings by full-text relevance to the query's words, most relevant first.
     *
     * @return array{bookmarks: list<string>, chunks: list<string>, chunkBookmarks: array<string, string>}
     */
    private function byWords(WorkspaceId $workspaceId, string $query): array
    {
        $tsQuery = "websearch_to_tsquery('simple', ?)";

        /** @var list<object{id: string, bookmark_id: string, rank: float}> $chunks */
        $chunks = $this->db->table('chunks')
            ->select(['id', 'bookmark_id'])
            ->selectRaw("ts_rank_cd(search_vector, {$tsQuery}) AS rank", [$query])
            ->where('workspace_id', $workspaceId->value)
            ->whereRaw("search_vector @@ {$tsQuery}", [$query])
            ->orderByDesc('rank')
            ->limit(self::CANDIDATES)
            ->get()->all();

        /** @var list<object{bookmark_id: string, rank: float}> $documents */
        $documents = $this->db->table('search_documents')
            ->select(['bookmark_id'])
            ->selectRaw("ts_rank_cd(search_vector, {$tsQuery}) AS rank", [$query])
            ->where('workspace_id', $workspaceId->value)
            ->whereRaw("search_vector @@ {$tsQuery}", [$query])
            ->orderByDesc('rank')
            ->limit(self::CANDIDATES)
            ->get()->all();

        $candidates = [...$documents, ...$chunks];
        usort($candidates, fn (object $a, object $b) => $b->rank <=> $a->rank);

        return [
            'bookmarks' => array_values(array_unique(array_map(fn (object $row) => $row->bookmark_id, $candidates))),
            'chunks' => array_map(fn (object $row) => $row->id, $chunks),
            'chunkBookmarks' => array_column($chunks, 'bookmark_id', 'id'),
        ];
    }

    /**
     * The best Chunk of each Bookmark: the first of its Chunks in the fused Chunk ranking.
     *
     * @param  array<string, float>  $chunkScores
     * @param  array<string, string>  $chunkBookmarks  chunk id => bookmark id
     * @return array<string, string> bookmark id => chunk id
     */
    private function bestChunks(array $chunkScores, array $chunkBookmarks): array
    {
        $best = [];

        foreach (array_keys($chunkScores) as $chunkId) {
            $best[$chunkBookmarks[$chunkId]] ??= $chunkId;
        }

        return $best;
    }

    /**
     * @param  list<string>  $bookmarkIds  best first
     * @param  array<string, string>  $bestChunks
     * @return list<SearchResult>
     */
    private function results(WorkspaceId $workspaceId, array $bookmarkIds, array $bestChunks): array
    {
        if ($bookmarkIds === []) {
            return [];
        }

        /** @var array<string, object{bookmark_id: string, url: string, title: ?string, summary: ?string}> $documents */
        $documents = $this->db->table('search_documents')
            ->where('workspace_id', $workspaceId->value)
            ->whereIn('bookmark_id', $bookmarkIds)
            ->get(['bookmark_id', 'url', 'title', 'summary'])
            ->keyBy('bookmark_id')
            ->all();

        /** @var array<string, string> $chunks */
        $chunks = $this->db->table('chunks')
            ->where('workspace_id', $workspaceId->value)
            ->whereIn('id', array_values($bestChunks))
            ->pluck('text', 'id')
            ->all();

        $results = [];

        foreach ($bookmarkIds as $bookmarkId) {
            $document = $documents[$bookmarkId] ?? null;

            if ($document === null) {
                continue;
            }

            $results[] = new SearchResult(
                bookmarkId: $bookmarkId,
                url: $document->url,
                title: $document->title,
                summary: $document->summary,
                chunk: isset($bestChunks[$bookmarkId]) ? ($chunks[$bestChunks[$bookmarkId]] ?? null) : null,
            );
        }

        return $results;
    }
}
