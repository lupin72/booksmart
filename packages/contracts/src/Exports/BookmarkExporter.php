<?php

namespace Booksmart\Contracts\Exports;

/**
 * An export of a Workspace's Bookmarks in a format of the Plugin's choosing
 * (e.g. Markdown files for an Obsidian vault). Owners download it from the
 * Plugins settings page. Declare it in your Plugin's `Plugins\Extensions`
 * and build it from what the Plugin kept from the public events.
 */
interface BookmarkExporter
{
    /**
     * Identifies the export within its Plugin: lower-case letters, digits and
     * dashes (e.g. "obsidian").
     */
    public function id(): string;

    /**
     * The name Owners see on the download link, e.g. "Obsidian vault (Markdown)".
     */
    public function name(): string;

    /**
     * Write the Workspace's export to a file. Booksmart sends it to the Owner
     * and deletes it afterwards, so write it to a temporary file.
     */
    public function export(string $workspaceId): ExportFile;
}
