<?php

namespace Booksmart\Contracts\Sources;

/**
 * A Source: a kind of file holding many Bookmarks at once (a browser
 * bookmarks export, a Pocket archive...). A Member uploads one to Import it:
 * Booksmart reads its entries through the BookmarkSource and Captures each
 * one, skipping URLs the Workspace already has. Declare it in your Plugin's
 * `Plugins\Extensions`.
 */
interface BookmarkSource
{
    /**
     * Identifies the Source within its Plugin: lower-case letters, digits and
     * dashes (e.g. "netscape-html").
     */
    public function id(): string;

    /**
     * The name Members pick on the Import form, e.g. "Browser bookmarks (HTML export)".
     */
    public function name(): string;

    /**
     * Read the uploaded file. Entries are Captured as they are yielded, so
     * yield them one by one (a generator) rather than building a huge list.
     * Skip entries you cannot use; Booksmart counts URLs it refuses.
     *
     * @return iterable<SourceEntry>
     *
     * @throws SourceUnreadable when the file is not of this kind or is broken (the reason is shown to the Member)
     */
    public function entries(SourceFile $file): iterable;
}
