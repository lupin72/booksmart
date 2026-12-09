<?php

namespace App\Identity\Application;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspacePluginRepository;
use App\Identity\Read\InstalledPlugins;
use SensitiveParameter;

/**
 * An Owner saves the Workspace's settings of an installed Plugin. Only the
 * Plugin's declared settings are kept. A blank text value clears it; a blank
 * secret keeps the one saved before (secrets are never shown back) unless
 * the Owner asks to remove it.
 */
final readonly class ConfigurePlugin
{
    public function __construct(
        private InstalledPlugins $installed,
        private WorkspacePluginRepository $workspacePlugins,
    ) {}

    /**
     * @param  array<string, string|null>  $submitted  values by Setting key
     * @param  list<string>  $removedSecrets  keys of saved secrets to remove
     *
     * @throws PluginNotFound
     */
    public function handle(WorkspaceId $workspaceId, string $pluginId, #[SensitiveParameter] array $submitted, array $removedSecrets = []): void
    {
        $plugin = $this->installed->find($pluginId) ?? throw new PluginNotFound($pluginId);
        $saved = $this->workspacePlugins->settings($workspaceId, $pluginId);
        $values = [];

        foreach ($plugin->settings() as $setting) {
            $value = trim((string) ($submitted[$setting->key] ?? ''));

            if ($value !== '') {
                $values[$setting->key] = $value;
            } elseif ($setting->secret && isset($saved[$setting->key]) && ! in_array($setting->key, $removedSecrets, true)) {
                $values[$setting->key] = $saved[$setting->key];
            }
        }

        $this->workspacePlugins->putSettings($workspaceId, $pluginId, $values);
    }
}
