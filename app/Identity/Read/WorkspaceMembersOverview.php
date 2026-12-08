<?php

namespace App\Identity\Read;

use App\Identity\Domain\WorkspaceId;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side (ADR-0005): who is in a Workspace and who is invited to it.
 */
final readonly class WorkspaceMembersOverview
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<MemberSummary>
     */
    public function members(WorkspaceId $workspaceId): array
    {
        /** @var list<object{id: int, name: string, email: string, role: string}> $rows */
        $rows = $this->db->table('workspace_members')
            ->join('users', 'users.id', '=', 'workspace_members.user_id')
            ->where('workspace_members.workspace_id', $workspaceId->value)
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->get(['users.id', 'users.name', 'users.email', 'workspace_members.role'])
            ->all();

        return array_map(fn (object $row) => new MemberSummary(
            id: (int) $row->id,
            name: $row->name,
            email: $row->email,
            role: $row->role,
        ), $rows);
    }

    /**
     * Invitations not yet accepted and not expired.
     *
     * @return list<InvitationSummary>
     */
    public function pendingInvitations(WorkspaceId $workspaceId): array
    {
        /** @var list<object{id: string, email: string, role: string, expires_at: string}> $rows */
        $rows = $this->db->table('workspace_invitations')
            ->where('workspace_id', $workspaceId->value)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->orderBy('email')
            ->get(['id', 'email', 'role', 'expires_at'])
            ->all();

        return array_map(fn (object $row) => new InvitationSummary(
            id: $row->id,
            email: $row->email,
            role: $row->role,
            expiresAt: (new DateTimeImmutable($row->expires_at))->format(DATE_ATOM),
        ), $rows);
    }
}
