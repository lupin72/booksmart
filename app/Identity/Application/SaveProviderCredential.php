<?php

namespace App\Identity\Application;

use App\Identity\Domain\AiProvider;
use App\Identity\Domain\ProviderCredentialRepository;
use App\Identity\Domain\ProviderCredentialValue;
use App\Identity\Domain\WorkspaceId;
use SensitiveParameter;

/**
 * An Owner saves or replaces the Workspace's key for one provider.
 */
final readonly class SaveProviderCredential
{
    public function __construct(private ProviderCredentialRepository $credentials) {}

    public function handle(WorkspaceId $workspaceId, AiProvider $provider, #[SensitiveParameter] string $key): void
    {
        $this->credentials->put($workspaceId, $provider, ProviderCredentialValue::fromString($key));
    }
}
