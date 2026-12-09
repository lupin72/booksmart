<?php

namespace App\Identity\Application;

/**
 * An Owner enabled a Plugin that was off for the Workspace. Internal to the
 * core.
 */
final readonly class PluginEnabled
{
    public function __construct(
        public string $pluginId,
        public string $workspaceId,
    ) {}
}
