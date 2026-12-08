<?php

namespace App\Identity\Read;

use App\Identity\Domain\Invitation;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side (ADR-0005): what the invitee sees when opening an invitation link.
 */
final readonly class InvitationDetails
{
    public function __construct(
        public string $workspace,
        public string $email,
        public string $role,
        public bool $hasAccount,
    ) {}

    /**
     * Returns null when the link is unknown, already used or expired.
     */
    public static function forToken(ConnectionInterface $db, string $token): ?self
    {
        /** @var object{workspace: string, email: string, role: string}|null $row */
        $row = $db->table('workspace_invitations')
            ->join('workspaces', 'workspaces.id', '=', 'workspace_invitations.workspace_id')
            ->where('workspace_invitations.token_hash', Invitation::hashToken($token))
            ->whereNull('workspace_invitations.accepted_at')
            ->where('workspace_invitations.expires_at', '>', now())
            ->first(['workspaces.name as workspace', 'workspace_invitations.email', 'workspace_invitations.role']);

        if ($row === null) {
            return null;
        }

        return new self(
            workspace: $row->workspace,
            email: $row->email,
            role: $row->role,
            hasAccount: $db->table('users')->whereRaw('lower(email) = ?', [$row->email])->exists(),
        );
    }
}
