<?php

namespace Booksmart\Contracts\Sources;

/**
 * The file a Member uploaded to Import, in the Workspace it is Imported into.
 */
final readonly class SourceFile
{
    /**
     * @param  string  $path  absolute path of the uploaded file on local disk; read it, never move or delete it
     * @param  string  $name  the file's name on the Member's device, e.g. "bookmarks.html"
     */
    public function __construct(
        public string $workspaceId,
        public string $path,
        public string $name,
    ) {}
}
