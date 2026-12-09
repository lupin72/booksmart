<?php

namespace App\Identity\Read;

use App\Identity\Domain\WorkspaceId;
use Booksmart\Contracts\Exports\BookmarkExporter;

/**
 * The exports a Workspace's Owners can download: the BookmarkExporters of
 * the Plugins the Workspace enabled.
 */
final readonly class PluginExports
{
    public function __construct(
        private InstalledPlugins $installed,
        private EnabledPlugins $enabledPlugins,
    ) {}

    /**
     * Null when the Plugin is not enabled in the Workspace or has no such export.
     */
    public function find(WorkspaceId $workspaceId, string $pluginId, string $exporterId): ?BookmarkExporter
    {
        foreach ($this->of($workspaceId, $pluginId) as $exporter) {
            if ($exporter->id() === $exporterId) {
                return $exporter;
            }
        }

        return null;
    }

    /**
     * @return list<BookmarkExporter>
     */
    public function of(WorkspaceId $workspaceId, string $pluginId): array
    {
        if (! $this->enabledPlugins->isEnabled($pluginId, $workspaceId)) {
            return [];
        }

        $exporters = [];

        foreach ($this->installed->extensions(BookmarkExporter::class) as $extension) {
            if ($extension->pluginId === $pluginId) {
                $exporters[] = $extension->extension;
            }
        }

        return $exporters;
    }
}
