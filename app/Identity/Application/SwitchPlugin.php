<?php

namespace App\Identity\Application;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspacePluginRepository;
use App\Identity\Read\InstalledPlugins;

/**
 * An Owner enables or disables an installed Plugin for the Workspace. Only
 * available Plugins (on the SaaS: allow-listed) can be enabled; any Plugin
 * can be disabled.
 */
final readonly class SwitchPlugin
{
    public function __construct(
        private InstalledPlugins $installed,
        private WorkspacePluginRepository $workspacePlugins,
    ) {}

    /**
     * @throws PluginNotFound
     * @throws PluginUnavailable
     */
    public function handle(WorkspaceId $workspaceId, string $pluginId, bool $enabled): void
    {
        if ($this->installed->find($pluginId) === null) {
            throw new PluginNotFound($pluginId);
        }

        if ($enabled && ! $this->installed->isAvailable($pluginId)) {
            throw new PluginUnavailable($pluginId);
        }

        $this->workspacePlugins->setEnabled($workspaceId, $pluginId, $enabled);
    }
}
