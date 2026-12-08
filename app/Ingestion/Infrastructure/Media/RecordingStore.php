<?php

namespace App\Ingestion\Infrastructure\Media;

use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Keeps what is known about the recording behind a video or audio Bookmark.
 */
final readonly class RecordingStore
{
    public function __construct(private ConnectionInterface $db) {}

    public function put(string $workspaceId, string $bookmarkId, Recording $recording): void
    {
        $now = now();

        $this->db->table('media_recordings')->upsert([[
            'bookmark_id' => $bookmarkId,
            'workspace_id' => $workspaceId,
            'title' => $recording->title,
            'channel' => $recording->channel,
            'duration_seconds' => $recording->durationSeconds,
            'thumbnail_url' => $recording->thumbnailUrl,
            'published_on' => $recording->publishedOn?->format('Y-m-d'),
            'language' => $recording->language,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['bookmark_id'], ['title', 'channel', 'duration_seconds', 'thumbnail_url', 'published_on', 'language', 'updated_at']);
    }

    public function find(string $bookmarkId): ?Recording
    {
        /** @var object{title: string, channel: ?string, duration_seconds: ?int, thumbnail_url: ?string, published_on: ?string, language: ?string}|null $row */
        $row = $this->db->table('media_recordings')->where('bookmark_id', $bookmarkId)->first();

        if ($row === null) {
            return null;
        }

        return new Recording(
            title: $row->title,
            channel: $row->channel,
            durationSeconds: $row->duration_seconds === null ? null : (int) $row->duration_seconds,
            thumbnailUrl: $row->thumbnail_url,
            publishedOn: $row->published_on === null ? null : new DateTimeImmutable($row->published_on),
            language: $row->language,
        );
    }
}
