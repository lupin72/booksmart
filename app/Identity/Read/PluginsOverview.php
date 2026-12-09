<?php

namespace App\Identity\Read;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspacePluginRepository;
use Booksmart\Contracts\Exports\BookmarkExporter;
use Booksmart\Contracts\Plugins\Setting;

/**
 * Read side (ADR-0005): the installed Plugins as an Owner of the Workspace
 * sees them. Secret setting values never leave the server.
 */
final readonly class PluginsOverview
{
    public function __construct(
        private InstalledPlugins $installed,
        private WorkspacePluginRepository $workspacePlugins,
        private PluginExports $exports,
    ) {}

    /**
     * @return list<PluginSummary>
     */
    public function of(WorkspaceId $workspaceId): array
    {
        $summaries = [];

        foreach ($this->installed->all() as $plugin) {
            $values = $this->workspacePlugins->settings($workspaceId, $plugin->id());

            $summaries[] = new PluginSummary(
                id: $plugin->id(),
                name: $plugin->name(),
                description: $plugin->description(),
                available: $this->installed->isAvailable($plugin->id()),
                enabled: $this->workspacePlugins->isEnabled($workspaceId, $plugin->id(), $this->installed->isEnabledByDefault($plugin->id())),
                settings: array_map(fn (Setting $setting) => [
                    'key' => $setting->key,
                    'label' => $setting->label,
                    'help' => $setting->help,
                    'secret' => $setting->secret,
                    'configured' => isset($values[$setting->key]),
                    'value' => $setting->secret ? null : ($values[$setting->key] ?? null),
                ], $plugin->settings()),
                exports: array_map(fn (BookmarkExporter $exporter) => [
                    'name' => $exporter->name(),
                    'url' => route('plugins.exports.download', [$plugin->id(), $exporter->id()]),
                ], $this->exports->of($workspaceId, $plugin->id())),
            );
        }

        return $summaries;
    }
}
