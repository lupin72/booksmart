<?php

namespace App\Bookmarking\Domain;

use App\Identity\Domain\WorkspaceId;

interface BookmarkRepository
{
    public function nextIdentity(): BookmarkId;

    public function find(BookmarkId $id): ?Bookmark;

    public function findByCanonicalUrl(WorkspaceId $workspaceId, CanonicalUrl $canonicalUrl): ?Bookmark;

    /**
     * Insert a new Bookmark, or update one only if nobody saved it since it
     * was loaded.
     *
     * @throws DuplicateCanonicalUrl when another Bookmark of the Workspace has the same Canonical URL
     * @throws BookmarkChangedMeanwhile when it was saved by someone else since it was loaded
     */
    public function save(Bookmark $bookmark): void;

    /**
     * Remove the Bookmark and everything stored with it (hard delete).
     */
    public function delete(Bookmark $bookmark): void;
}
