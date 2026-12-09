<?php

namespace App\Ingestion\Infrastructure\Media;

use Illuminate\Database\ConnectionInterface;

/**
 * The Transcript of each audio chunk of a recording while it is being
 * transcribed. Finished chunks survive a failure, so transcribing again only
 * does the chunks still missing; the rows go once the Transcript is stitched.
 */
final readonly class AudioChunks
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * Expect this many chunks. Transcripts already recorded are kept when the
     * recording splits into the same number of chunks as before.
     */
    public function expect(string $workspaceId, string $bookmarkId, int $count): void
    {
        $known = $this->db->table('audio_chunks')->where('bookmark_id', $bookmarkId)->count();

        if ($known === $count) {
            return;
        }

        $now = now();

        $this->db->transaction(function () use ($workspaceId, $bookmarkId, $count, $now) {
            $this->forget($bookmarkId);
            $this->db->table('audio_chunks')->insert(array_map(fn (int $position) => [
                'bookmark_id' => $bookmarkId,
                'workspace_id' => $workspaceId,
                'position' => $position,
                'transcript' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ], range(0, $count - 1)));
        });
    }

    /**
     * @return list<int> positions of the chunks with no Transcript yet
     */
    public function missing(string $bookmarkId): array
    {
        $positions = $this->db->table('audio_chunks')
            ->where('bookmark_id', $bookmarkId)
            ->whereNull('transcript')
            ->orderBy('position')
            ->pluck('position');

        $missing = [];

        foreach ($positions as $position) {
            if (is_numeric($position)) {
                $missing[] = (int) $position;
            }
        }

        return $missing;
    }

    /**
     * Whether the chunk is expected and has no Transcript yet. False once it
     * is transcribed, or when the Bookmark was deleted meanwhile.
     */
    public function awaitsTranscript(string $bookmarkId, int $position): bool
    {
        return $this->db->table('audio_chunks')
            ->where('bookmark_id', $bookmarkId)
            ->where('position', $position)
            ->whereNull('transcript')
            ->exists();
    }

    public function record(string $bookmarkId, int $position, string $transcript): void
    {
        $this->db->table('audio_chunks')
            ->where('bookmark_id', $bookmarkId)
            ->where('position', $position)
            ->update(['transcript' => $transcript, 'updated_at' => now()]);
    }

    /**
     * The whole Transcript, chunks in order, or null until every chunk has one.
     */
    public function transcript(string $bookmarkId): ?string
    {
        /** @var list<?string> $parts */
        $parts = $this->db->table('audio_chunks')
            ->where('bookmark_id', $bookmarkId)
            ->orderBy('position')
            ->pluck('transcript')
            ->all();

        if ($parts === [] || in_array(null, $parts, true)) {
            return null;
        }

        return trim(implode(' ', array_filter(array_map(trim(...), $parts), fn (string $part) => $part !== '')));
    }

    public function forget(string $bookmarkId): void
    {
        $this->db->table('audio_chunks')->where('bookmark_id', $bookmarkId)->delete();
    }
}
