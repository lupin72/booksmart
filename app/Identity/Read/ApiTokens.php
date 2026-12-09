<?php

namespace App\Identity\Read;

use App\Identity\Domain\WorkspaceId;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side (ADR-0005): a Member's API Tokens in one Workspace, newest
 * first. Token values are never read here.
 */
final readonly class ApiTokens
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<ApiTokenSummary>
     */
    public function of(int $userId, WorkspaceId $workspaceId): array
    {
        /** @var list<object{id: int, name: string, abilities: ?string, last_used_at: ?string, created_at: string}> $rows */
        $rows = $this->db->table('personal_access_tokens')
            ->where('tokenable_type', (new User)->getMorphClass())
            ->where('tokenable_id', $userId)
            ->where('workspace_id', $workspaceId->value)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'name', 'abilities', 'last_used_at', 'created_at'])
            ->all();

        return array_map(fn (object $row) => new ApiTokenSummary(
            id: $row->id,
            name: $row->name,
            abilities: $this->abilities($row->abilities),
            lastUsedAt: $row->last_used_at === null ? null : (new DateTimeImmutable($row->last_used_at))->format(DATE_ATOM),
            createdAt: (new DateTimeImmutable($row->created_at))->format(DATE_ATOM),
        ), $rows);
    }

    /**
     * @return list<string>
     */
    private function abilities(?string $json): array
    {
        $abilities = json_decode($json ?? '[]', true);

        return is_array($abilities) ? array_values(array_filter($abilities, is_string(...))) : [];
    }
}
