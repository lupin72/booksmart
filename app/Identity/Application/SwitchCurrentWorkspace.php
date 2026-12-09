<?php

namespace App\Identity\Application;

use App\Identity\Domain\UserId;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use App\Models\User;

/**
 * Makes one of the user's Workspaces their current Workspace.
 */
final readonly class SwitchCurrentWorkspace
{
    public function __construct(private WorkspaceRepository $workspaces) {}

    /**
     * @throws WorkspaceNotFound when the Workspace does not exist or the user is not one of its Members
     */
    public function handle(User $user, WorkspaceId $id): void
    {
        $workspace = $this->workspaces->find($id);

        if ($workspace === null || ! $workspace->hasMember(new UserId($user->id))) {
            throw new WorkspaceNotFound($id);
        }

        $user->forceFill(['current_workspace_id' => $workspace->id->value])->save();
    }
}
