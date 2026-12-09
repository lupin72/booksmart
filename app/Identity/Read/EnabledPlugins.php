<?php

namespace App\Identity\Read;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspacePluginRepository;

/**
 * Which installed Plugins run for a Workspace: those its Owners enabled, or
 * that are enabled by default and no Owner disabled, that are still available (installed and, on the SaaS, allow-listed).
 */
final readonly class EnabledPlugins
{
    public function __construct(
        private InstalledPlugins $installed,
        private WorkspacePluginRepository $workspacePlugins,
    ) {}

    public function isEnabled(string $pluginId, WorkspaceId|string $workspaceId): bool
    {
        return $this->installed->isAvailable($pluginId)
            && $this->workspacePlugins->isEnabled(is_string($workspaceId) ? WorkspaceId::fromString($workspaceId) : $workspaceId, $pluginId, $this->installed->isEnabledByDefault($pluginId));
    }

    /**
     * The extensions that run for the Workspace: the core's and those of the
     * Plugins it enabled, in the given order.
     *
     * @template T of object
     *
     * @param  list<PluginExtension<T>>  $extensions
     * @return list<T>
     */
    public function extensionsFor(array $extensions, WorkspaceId|string $workspaceId): array
    {
        $enabled = [];
        $running = [];

        foreach ($extensions as $extension) {
            if ($extension->pluginId !== null) {
                $enabled[$extension->pluginId] ??= $this->isEnabled($extension->pluginId, $workspaceId);

                if (! $enabled[$extension->pluginId]) {
                    continue;
                }
            }

            $running[] = $extension->extension;
        }

        return $running;
    }
}
