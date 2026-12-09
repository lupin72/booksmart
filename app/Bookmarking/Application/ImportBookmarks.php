<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\InvalidUrl;
use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\Sources\BookmarkSource;
use Booksmart\Contracts\Sources\SourceFile;
use Booksmart\Contracts\Sources\SourceUnreadable;
use InvalidArgumentException;

/**
 * Import: Capture every entry a Source finds in an uploaded file. The tags
 * an entry carries become User Tags and its read state is kept; URLs the
 * Workspace already has (by Canonical URL) are left as they are.
 */
final readonly class ImportBookmarks
{
    public function __construct(
        private CaptureBookmark $capture,
        private WorkspaceBookmarks $bookmarks,
    ) {}

    /**
     * @throws SourceUnreadable
     */
    public function handle(WorkspaceId $workspaceId, BookmarkSource $source, SourceFile $file): ImportSummary
    {
        $captured = $alreadySaved = $refused = 0;

        foreach ($source->entries($file) as $entry) {
            try {
                $capture = $this->capture->handle($workspaceId, $entry->url);
            } catch (InvalidUrl) {
                $refused++;

                continue;
            }

            if ($capture->alreadyCaptured) {
                $alreadySaved++;

                continue;
            }

            $captured++;

            if ($entry->tags !== [] || $entry->read !== null) {
                $bookmark = $this->bookmarks->get($workspaceId, $capture->bookmarkId->value);

                foreach ($entry->tags as $tag) {
                    try {
                        $bookmark->tag($tag);
                    } catch (InvalidArgumentException) {
                        // a blank tag in the file
                    }
                }

                if ($entry->read !== null) {
                    $bookmark->markRead($entry->read);
                }

                $this->bookmarks->save($bookmark);
            }
        }

        return new ImportSummary($captured, $alreadySaved, $refused);
    }
}
