<?php

namespace App\Identity\Infrastructure;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspacePluginRepository;
use Booksmart\Contracts\Plugins\PluginSettings;

/**
 * The PluginSettings given to the classes of one Plugin: they read that
 * Plugin's settings and no other's.
 */
final readonly class OnePluginSettings implements PluginSettings
{
    public function __construct(
        private string $pluginId,
        private WorkspacePluginRepository $workspacePlugins,
    ) {}

    public function forWorkspace(string $workspaceId): array
    {
        return $this->workspacePlugins->settings(WorkspaceId::fromString($workspaceId), $this->pluginId);
    }
}
