<?php

namespace Booksmart\Plugins\ExportMarkdown;

use Booksmart\Contracts\Events\ReadyBookmark;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * The Plugin's own table: one copy of each Bookmark it exports, with the
 * file name chosen the first time the Bookmark was Ready.
 */
final readonly class ExportedBookmarks
{
    private const string TABLE = 'export_markdown_bookmarks';

    public function __construct(private ConnectionInterface $db) {}

    /**
     * Keep the Ready Bookmark, replacing an earlier copy but not its file name.
     */
    public function keep(string $workspaceId, string $bookmarkId, ReadyBookmark $bookmark): void
    {
        $this->db->transaction(function () use ($workspaceId, $bookmarkId, $bookmark) {
            $exists = $this->db->table(self::TABLE)->where('bookmark_id', $bookmarkId)->lockForUpdate()->exists();

            if ($exists) {
                $this->db->table(self::TABLE)->where('bookmark_id', $bookmarkId)->update([
                    'bookmark' => StoredBookmark::encode($bookmark),
                    'is_ready' => true,
                    'updated_at' => Carbon::now(),
                ]);

                return;
            }

            $this->db->table(self::TABLE)->insert([
                'bookmark_id' => $bookmarkId,
                'workspace_id' => $workspaceId,
                'file_name' => FileName::for($bookmarkId, $bookmark->title),
                'is_ready' => true,
                'bookmark' => StoredBookmark::encode($bookmark),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        });
    }

    /**
     * Change the kept copy, if there is one.
     *
     * @param  Closure(ReadyBookmark): ReadyBookmark  $change
     */
    public function change(string $bookmarkId, Closure $change): void
    {
        $this->db->transaction(function () use ($bookmarkId, $change) {
            $stored = $this->db->table(self::TABLE)->where('bookmark_id', $bookmarkId)->lockForUpdate()->value('bookmark');

            if (! is_string($stored)) {
                return;
            }

            $this->db->table(self::TABLE)->where('bookmark_id', $bookmarkId)->update([
                'bookmark' => StoredBookmark::encode($change(StoredBookmark::decode($stored))),
                'updated_at' => Carbon::now(),
            ]);
        });
    }

    /**
     * Leave the Bookmark out of the export (it is no longer Ready) but keep its file name.
     */
    public function setAside(string $bookmarkId): void
    {
        $this->db->table(self::TABLE)->where('bookmark_id', $bookmarkId)->update(['is_ready' => false]);
    }

    public function forget(string $bookmarkId): void
    {
        $this->db->table(self::TABLE)->where('bookmark_id', $bookmarkId)->delete();
    }

    /**
     * The Workspace's Ready Bookmarks, with their file names.
     *
     * @return iterable<array{fileName: string, bookmarkId: string, bookmark: ReadyBookmark}>
     */
    public function readyIn(string $workspaceId): iterable
    {
        $rows = $this->db->table(self::TABLE)
            ->where('workspace_id', $workspaceId)
            ->where('is_ready', true)
            ->select(['bookmark_id', 'file_name', 'bookmark'])
            ->lazyById(100, 'bookmark_id');

        foreach ($rows as $row) {
            /** @var object{bookmark_id: string, file_name: string, bookmark: string} $row */
            yield [
                'fileName' => $row->file_name,
                'bookmarkId' => $row->bookmark_id,
                'bookmark' => StoredBookmark::decode($row->bookmark),
            ];
        }
    }
}
