<?php

namespace App\Identity\Read;

use App\Identity\Domain\AiProvider;
use App\Identity\Domain\WorkspaceId;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side (ADR-0005): which providers a Workspace has Provider Credentials
 * for. Keys are never read here.
 */
final readonly class ProviderCredentialsOverview
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * One entry per supported provider, in a fixed order.
     *
     * @return list<ProviderCredentialSummary>
     */
    public function of(WorkspaceId $workspaceId): array
    {
        /** @var array<string, string> $updated */
        $updated = $this->db->table('workspace_provider_credentials')
            ->where('workspace_id', $workspaceId->value)
            ->pluck('updated_at', 'provider')
            ->all();

        return array_map(fn (AiProvider $provider) => new ProviderCredentialSummary(
            provider: $provider->value,
            label: $provider->label(),
            powers: $provider->powers(),
            configured: isset($updated[$provider->value]),
            updatedAt: isset($updated[$provider->value])
                ? (new DateTimeImmutable($updated[$provider->value]))->format(DATE_ATOM)
                : null,
        ), AiProvider::cases());
    }
}
