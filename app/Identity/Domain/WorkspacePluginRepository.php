<?php

namespace App\Identity\Domain;

/**
 * Which Plugins each Workspace enabled, and the settings its Owners saved
 * for them (kept encrypted).
 */
interface WorkspacePluginRepository
{
    public function isEnabled(WorkspaceId $workspaceId, string $pluginId): bool;

    public function setEnabled(WorkspaceId $workspaceId, string $pluginId, bool $enabled): void;

    /**
     * @return array<string, string> decrypted values by Setting key
     */
    public function settings(WorkspaceId $workspaceId, string $pluginId): array;

    /**
     * @param  array<string, string>  $values  every value to keep, by Setting key
     */
    public function putSettings(WorkspaceId $workspaceId, string $pluginId, array $values): void;
}
