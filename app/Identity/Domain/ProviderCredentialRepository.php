<?php

namespace App\Identity\Domain;

/**
 * A Workspace's Provider Credentials: at most one key per provider, stored encrypted.
 */
interface ProviderCredentialRepository
{
    public function find(WorkspaceId $workspaceId, AiProvider $provider): ?ProviderKey;

    /**
     * Saves the key, replacing any earlier one for that provider.
     */
    public function put(WorkspaceId $workspaceId, AiProvider $provider, ProviderKey $key): void;

    public function remove(WorkspaceId $workspaceId, AiProvider $provider): void;
}
