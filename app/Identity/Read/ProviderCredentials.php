<?php

namespace App\Identity\Read;

use App\Identity\Domain\AiProvider;
use App\Identity\Domain\ProviderCredentialRepository;
use App\Identity\Domain\WorkspaceId;

/**
 * The decrypted Provider Credentials Processing uses for a Workspace's AI
 * calls (Enrichment, embeddings, transcription). Server side only: never
 * put what this returns in a response.
 */
final readonly class ProviderCredentials
{
    public function __construct(private ProviderCredentialRepository $credentials) {}

    /**
     * A laravel/ai provider configuration for `Ai::build()` (ADR-0003), or
     * null when the Workspace has no key for that provider.
     *
     * @return array{name: string, driver: string, key: string}|null
     */
    public function providerConfig(WorkspaceId $workspaceId, AiProvider $provider): ?array
    {
        $key = $this->credentials->find($workspaceId, $provider);

        return $key === null ? null : [
            'name' => 'workspace-'.$provider->value,
            'driver' => $provider->value,
            'key' => $key->reveal(),
        ];
    }
}
