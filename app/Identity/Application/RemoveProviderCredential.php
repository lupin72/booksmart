<?php

namespace App\Identity\Application;

use App\Identity\Domain\AiProvider;
use App\Identity\Domain\ProviderCredentialRepository;
use App\Identity\Domain\WorkspaceId;

/**
 * An Owner removes the Workspace's key for one provider.
 */
final readonly class RemoveProviderCredential
{
    public function __construct(private ProviderCredentialRepository $credentials) {}

    public function handle(WorkspaceId $workspaceId, AiProvider $provider): void
    {
        $this->credentials->remove($workspaceId, $provider);
    }
}
