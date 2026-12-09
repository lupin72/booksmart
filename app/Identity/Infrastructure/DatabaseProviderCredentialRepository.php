<?php

namespace App\Identity\Infrastructure;

use App\Identity\Domain\AiProvider;
use App\Identity\Domain\ProviderCredentialRepository;
use App\Identity\Domain\ProviderCredentialValue;
use App\Identity\Domain\WorkspaceId;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;

/**
 * Keys are encrypted with the application key before they reach the database.
 */
final readonly class DatabaseProviderCredentialRepository implements ProviderCredentialRepository
{
    public function __construct(
        private ConnectionInterface $db,
        private Encrypter $encrypter,
    ) {}

    public function find(WorkspaceId $workspaceId, AiProvider $provider): ?ProviderCredentialValue
    {
        $encrypted = $this->db->table('workspace_provider_credentials')
            ->where('workspace_id', $workspaceId->value)
            ->where('provider', $provider->value)
            ->value('encrypted_key');

        return is_string($encrypted)
            ? ProviderCredentialValue::fromString($this->encrypter->decryptString($encrypted))
            : null;
    }

    public function put(WorkspaceId $workspaceId, AiProvider $provider, ProviderCredentialValue $key): void
    {
        $now = now();

        $this->db->table('workspace_provider_credentials')->upsert(
            [[
                'workspace_id' => $workspaceId->value,
                'provider' => $provider->value,
                'encrypted_key' => $this->encrypter->encryptString($key->reveal()),
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['workspace_id', 'provider'],
            ['encrypted_key', 'updated_at'],
        );
    }

    public function remove(WorkspaceId $workspaceId, AiProvider $provider): void
    {
        $this->db->table('workspace_provider_credentials')
            ->where('workspace_id', $workspaceId->value)
            ->where('provider', $provider->value)
            ->delete();
    }
}
