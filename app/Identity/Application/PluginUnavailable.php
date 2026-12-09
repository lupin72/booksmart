<?php

namespace App\Identity\Application;

use RuntimeException;

/**
 * The Plugin is installed but this installation does not offer it to
 * Workspaces (on the SaaS, it is not on the allow-list).
 */
final class PluginUnavailable extends RuntimeException
{
    public function __construct(public readonly string $pluginId)
    {
        parent::__construct("Plugin [{$pluginId}] is not available on this installation.");
    }
}
