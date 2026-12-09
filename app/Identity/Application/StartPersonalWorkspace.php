<?php

namespace App\Identity\Application;

use App\Identity\Domain\UserId;
use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use App\Models\User;

/**
 * Gives a newly signed-up user their personal Workspace, owned by them and current.
 */
final readonly class StartPersonalWorkspace
{
    public function __construct(private WorkspaceRepository $workspaces) {}

    public function handle(User $user): WorkspaceId
    {
        $workspace = Workspace::startPersonal($this->workspaces->nextIdentity(), new UserId($user->id), $user->name);

        $this->workspaces->save($workspace);

        $user->forceFill(['current_workspace_id' => $workspace->id->value])->save();

        return $workspace->id;
    }
}
