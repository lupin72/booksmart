<?php

namespace App\Identity\Application;

use RuntimeException;

/**
 * No installed Plugin has this id.
 */
final class PluginNotFound extends RuntimeException
{
    public function __construct(public readonly string $pluginId)
    {
        parent::__construct("Plugin [{$pluginId}] is not installed.");
    }
}
