<?php

namespace App\Identity\Read;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspacePluginRepository;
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
                enabled: $this->workspacePlugins->isEnabled($workspaceId, $plugin->id()),
                settings: array_map(fn (Setting $setting) => [
                    'key' => $setting->key,
                    'label' => $setting->label,
                    'help' => $setting->help,
                    'secret' => $setting->secret,
                    'configured' => isset($values[$setting->key]),
                    'value' => $setting->secret ? null : ($values[$setting->key] ?? null),
                ], $plugin->settings()),
            );
        }

        return $summaries;
    }
}
