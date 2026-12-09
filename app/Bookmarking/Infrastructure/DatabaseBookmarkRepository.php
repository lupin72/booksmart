<?php

namespace App\Bookmarking\Infrastructure;

use App\Bookmarking\Domain\Bookmark;
use App\Bookmarking\Domain\BookmarkChangedMeanwhile;
use App\Bookmarking\Domain\BookmarkId;
use App\Bookmarking\Domain\BookmarkMetadata;
use App\Bookmarking\Domain\BookmarkRepository;
use App\Bookmarking\Domain\CanonicalUrl;
use App\Bookmarking\Domain\DuplicateCanonicalUrl;
use App\Bookmarking\Domain\ImportId;
use App\Bookmarking\Domain\Processing;
use App\Bookmarking\Domain\ProcessingState;
use App\Bookmarking\Domain\ProcessingStep;
use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\ContentType;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Persists the Bookmark aggregate with the query builder (ADR-0005).
 */
final readonly class DatabaseBookmarkRepository implements BookmarkRepository
{
    private const string SUGGESTED = 'suggested';

    private const string USER = 'user';

    public function __construct(private ConnectionInterface $db) {}

    public function nextIdentity(): BookmarkId
    {
        return BookmarkId::fromString(Str::uuid7()->toString());
    }

    public function find(BookmarkId $id): ?Bookmark
    {
        return $this->hydrate($this->db->table('bookmarks')->where('id', $id->value)->first());
    }

    public function findByCanonicalUrl(WorkspaceId $workspaceId, CanonicalUrl $canonicalUrl): ?Bookmark
    {
        return $this->hydrate($this->db->table('bookmarks')
            ->where('workspace_id', $workspaceId->value)
            ->where('canonical_url', $canonicalUrl->value)
            ->first());
    }

    public function save(Bookmark $bookmark): void
    {
        $now = now();
        $processing = $bookmark->processing();
        $metadata = $bookmark->metadata();

        $row = [
            'id' => $bookmark->id->value,
            'workspace_id' => $bookmark->workspaceId->value,
            'url' => $bookmark->url,
            'canonical_url' => $bookmark->canonicalUrl->value,
            'processing_state' => $processing->state->value,
            'failed_step' => $processing->failedStep?->value,
            'failure_reason' => $processing->failureReason,
            'resume_step' => $processing->resumeAt?->value,
            'content_type' => $metadata?->contentType->value,
            'title' => $metadata?->title,
            'author' => $metadata?->author,
            'published_at' => $metadata?->publishedAt,
            'language' => $metadata?->language,
            'image_url' => $metadata?->imageUrl,
            'digest_template_version' => $bookmark->digestTemplateVersion(),
            'is_favourite' => $bookmark->isFavourite(),
            'is_read' => $bookmark->isRead(),
            'note' => $bookmark->note(),
            'flag_reason' => $bookmark->flagReason(),
            'import_id' => $bookmark->importId()?->value,
            'updated_at' => $now,
        ];

        try {
            $this->db->transaction(function () use ($bookmark, $row, $now): void {
                if ($bookmark->version() === 0) {
                    $this->db->table('bookmarks')->insert([...$row, 'version' => 1, 'created_at' => $now]);
                } else {
                    $updated = $this->db->table('bookmarks')
                        ->where('id', $bookmark->id->value)
                        ->where('version', $bookmark->version())
                        ->update([...array_diff_key($row, ['id' => true, 'workspace_id' => true]), 'version' => $bookmark->version() + 1]);

                    if ($updated === 0) {
                        throw new BookmarkChangedMeanwhile("Bookmark [{$bookmark->id}] was saved by someone else since it was loaded.");
                    }
                }

                $this->db->table('bookmark_tags')->where('bookmark_id', $bookmark->id->value)->delete();
                $this->db->table('bookmark_tags')->insert([
                    ...$this->tagRows($bookmark, $bookmark->userTags(), $now, ['kind' => self::USER]),
                    ...$this->tagRows($bookmark, $bookmark->suggestedTags(), $now, ['kind' => self::SUGGESTED]),
                ]);

                $this->db->table('bookmark_removed_tags')->where('bookmark_id', $bookmark->id->value)->delete();
                $this->db->table('bookmark_removed_tags')->insert($this->tagRows($bookmark, $bookmark->removedTags(), $now));
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new DuplicateCanonicalUrl("Canonical URL [{$bookmark->canonicalUrl}] is already captured in Workspace [{$bookmark->workspaceId}].", previous: $e);
        }

        $bookmark->saved();
    }

    public function delete(Bookmark $bookmark): void
    {
        // Rows of every context that belong to the Bookmark go with it (foreign
        // keys cascade); stored files and unlinked rows go on BookmarkDeleted.
        $this->db->table('bookmarks')->where('id', $bookmark->id->value)->delete();
    }

    /**
     * @param  list<string>  $tags
     * @param  array<string, string>  $extra
     * @return list<array<string, mixed>>
     */
    private function tagRows(Bookmark $bookmark, array $tags, mixed $now, array $extra = []): array
    {
        return array_map(fn (string $tag) => [
            'bookmark_id' => $bookmark->id->value,
            'workspace_id' => $bookmark->workspaceId->value,
            'name' => $tag,
            ...$extra,
            'created_at' => $now,
            'updated_at' => $now,
        ], $tags);
    }

    private function hydrate(?object $row): ?Bookmark
    {
        if ($row === null) {
            return null;
        }

        /** @var object{id: string, workspace_id: string, url: string, canonical_url: string, processing_state: string, failed_step: ?string, failure_reason: ?string, resume_step: ?string, content_type: ?string, title: ?string, author: ?string, published_at: ?string, language: ?string, image_url: ?string, digest_template_version: ?int, is_favourite: bool, is_read: bool, note: ?string, flag_reason: ?string, import_id: ?string, version: int} $row */
        $metadata = $row->content_type === null ? null : new BookmarkMetadata(
            contentType: ContentType::from($row->content_type),
            title: (string) $row->title,
            author: $row->author,
            publishedAt: $row->published_at === null ? null : new DateTimeImmutable($row->published_at),
            language: $row->language,
            imageUrl: $row->image_url,
        );

        /** @var list<object{name: string, kind: string}> $tags */
        $tags = $this->db->table('bookmark_tags')
            ->where('bookmark_id', $row->id)
            ->orderBy('name')
            ->get(['name', 'kind'])
            ->all();

        /** @var list<string> $removedTags */
        $removedTags = $this->db->table('bookmark_removed_tags')
            ->where('bookmark_id', $row->id)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return Bookmark::reconstitute(
            id: BookmarkId::fromString($row->id),
            workspaceId: WorkspaceId::fromString($row->workspace_id),
            url: $row->url,
            canonicalUrl: CanonicalUrl::fromString($row->canonical_url),
            processing: Processing::reconstitute(
                ProcessingState::from($row->processing_state),
                $row->failed_step === null ? null : ProcessingStep::from($row->failed_step),
                $row->failure_reason,
                $row->resume_step === null ? null : ProcessingStep::from($row->resume_step),
            ),
            metadata: $metadata,
            suggestedTags: self::named($tags, self::SUGGESTED),
            digestTemplateVersion: $row->digest_template_version === null ? null : (int) $row->digest_template_version,
            userTags: self::named($tags, self::USER),
            removedTags: $removedTags,
            favourite: (bool) $row->is_favourite,
            read: (bool) $row->is_read,
            note: $row->note,
            flagReason: $row->flag_reason,
            importId: $row->import_id === null ? null : ImportId::fromString($row->import_id),
            version: (int) $row->version,
        );
    }

    /**
     * @param  list<object{name: string, kind: string}>  $tags
     * @return list<string>
     */
    private static function named(array $tags, string $kind): array
    {
        return array_values(array_map(
            fn (object $tag) => $tag->name,
            array_filter($tags, fn (object $tag) => $tag->kind === $kind),
        ));
    }
}
