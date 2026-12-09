<?php

namespace App\Identity\Application;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspacePluginRepository;
use App\Identity\Read\EnabledPlugins;
use App\Identity\Read\InstalledPlugins;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * An Owner enables or disables an installed Plugin for the Workspace. Only
 * available Plugins (on the SaaS: allow-listed) can be enabled; any Plugin
 * can be disabled. Enabling one that was off dispatches PluginEnabled.
 */
final readonly class SwitchPlugin
{
    public function __construct(
        private InstalledPlugins $installed,
        private WorkspacePluginRepository $workspacePlugins,
        private EnabledPlugins $enabledPlugins,
        private Dispatcher $events,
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

        $wasEnabled = $this->enabledPlugins->isEnabled($pluginId, $workspaceId);
        $this->workspacePlugins->setEnabled($workspaceId, $pluginId, $enabled);

        if ($enabled && ! $wasEnabled) {
            $this->events->dispatch(new PluginEnabled($pluginId, $workspaceId->value));
        }
    }
}
