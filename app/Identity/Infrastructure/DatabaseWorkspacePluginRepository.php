<?php

namespace App\Identity\Infrastructure;

use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspacePluginRepository;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;

/**
 * Settings are encrypted with the application key before they reach the database.
 */
final readonly class DatabaseWorkspacePluginRepository implements WorkspacePluginRepository
{
    public function __construct(
        private ConnectionInterface $db,
        private Encrypter $encrypter,
    ) {}

    public function isEnabled(WorkspaceId $workspaceId, string $pluginId, bool $byDefault = false): bool
    {
        $enabled = $this->db->table('workspace_plugins')
            ->where('workspace_id', $workspaceId->value)
            ->where('plugin', $pluginId)
            ->value('enabled');

        return $enabled === null ? $byDefault : (bool) $enabled;
    }

    public function setEnabled(WorkspaceId $workspaceId, string $pluginId, bool $enabled): void
    {
        $this->upsert($workspaceId, $pluginId, ['enabled' => $enabled]);
    }

    public function settings(WorkspaceId $workspaceId, string $pluginId): array
    {
        $encrypted = $this->db->table('workspace_plugins')
            ->where('workspace_id', $workspaceId->value)
            ->where('plugin', $pluginId)
            ->value('encrypted_settings');

        if (! is_string($encrypted)) {
            return [];
        }

        $values = json_decode($this->encrypter->decryptString($encrypted), true);

        return is_array($values)
            ? array_filter($values, fn (mixed $value, mixed $key) => is_string($key) && is_string($value), ARRAY_FILTER_USE_BOTH)
            : [];
    }

    public function putSettings(WorkspaceId $workspaceId, string $pluginId, array $values): void
    {
        $this->upsert($workspaceId, $pluginId, [
            'encrypted_settings' => $this->encrypter->encryptString(json_encode((object) $values, JSON_THROW_ON_ERROR)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function upsert(WorkspaceId $workspaceId, string $pluginId, array $columns): void
    {
        $now = now();

        $this->db->table('workspace_plugins')->upsert(
            [[
                'workspace_id' => $workspaceId->value,
                'plugin' => $pluginId,
                ...$columns,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['workspace_id', 'plugin'],
            [...array_keys($columns), 'updated_at'],
        );
    }
}
