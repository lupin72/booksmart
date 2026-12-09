<?php

namespace Booksmart\Contracts\Plugins;

/**
 * A Plugin's own settings, as each Workspace's Owners filled them in. Ask
 * for it in the constructor of a class declared in your Plugin's
 * Extensions: Booksmart gives each Plugin an instance that reads only that
 * Plugin's settings. Values are decrypted here and nowhere else; never log
 * them or put them in Content.
 */
interface PluginSettings
{
    /**
     * The values the Workspace saved, by Setting key. A setting never filled
     * in is missing from the array.
     *
     * @return array<string, string>
     */
    public function forWorkspace(string $workspaceId): array;
}
