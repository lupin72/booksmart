<?php

namespace App\Identity\Application;

use App\Identity\Domain\LastOwnerRequired;
use App\Identity\Domain\MemberNotFound;
use App\Identity\Domain\UserId;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

/**
 * An Owner removes someone from the Workspace. If it was the removed user's
 * current Workspace, they move to another one they belong to (if any).
 */
final readonly class RemoveMember
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws MemberNotFound
     * @throws LastOwnerRequired
     */
    public function handle(WorkspaceId $workspaceId, UserId $member): void
    {
        $this->db->transaction(function () use ($workspaceId, $member): void {
            $workspace = $this->workspaces->findForUpdate($workspaceId) ?? throw new MemberNotFound;

            $workspace->removeMember($member);

            $this->workspaces->save($workspace);

            $user = User::query()->find($member->value);

            if ($user !== null && $user->current_workspace_id === $workspaceId->value) {
                $next = $this->db->table('workspace_members')
                    ->where('user_id', $member->value)
                    ->orderBy('created_at')
                    ->value('workspace_id');

                $user->forceFill(['current_workspace_id' => is_string($next) ? $next : null])->save();
            }
        });
    }
}
