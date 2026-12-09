<?php

namespace App\Identity\Read;

use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Read side (ADR-0005): the Workspaces a user belongs to, straight from the database.
 */
final readonly class WorkspaceMemberships
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<WorkspaceSummary>
     */
    public function of(User $user): array
    {
        /** @var list<object{id: string, name: string, role: string}> $rows */
        $rows = $this->db->table('workspace_members')
            ->join('workspaces', 'workspaces.id', '=', 'workspace_members.workspace_id')
            ->where('workspace_members.user_id', $user->id)
            ->orderBy('workspaces.name')
            ->orderBy('workspaces.id')
            ->get(['workspaces.id', 'workspaces.name', 'workspace_members.role'])
            ->all();

        return array_map(fn (object $row) => new WorkspaceSummary(
            id: $row->id,
            name: $row->name,
            role: $row->role,
            current: $row->id === $user->current_workspace_id,
        ), $rows);
    }

    /**
     * One Workspace of the user, or null when they are not a Member of it.
     */
    public function find(User $user, string $workspaceId): ?WorkspaceSummary
    {
        foreach ($this->of($user) as $workspace) {
            if ($workspace->id === $workspaceId) {
                return $workspace;
            }
        }

        return null;
    }

    /**
     * Whether the user is a Member of the Workspace (any role).
     */
    public function isMember(User $user, string $workspaceId): bool
    {
        if (! Str::isUuid($workspaceId)) {
            return false;
        }

        return $this->db->table('workspace_members')
            ->where('user_id', $user->id)
            ->where('workspace_id', $workspaceId)
            ->exists();
    }
}
