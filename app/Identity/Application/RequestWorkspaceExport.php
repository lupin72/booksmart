<?php

namespace App\Identity\Application;

use App\Identity\Domain\OwnerRequired;
use App\Identity\Domain\UserId;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use App\Identity\Infrastructure\WorkspaceExports;

/**
 * An Owner asks for an export of the whole Workspace. It is built in the
 * background (ExportWorkspace), which emails them the download link.
 */
final readonly class RequestWorkspaceExport
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private WorkspaceExports $exports,
    ) {}

    /**
     * @throws WorkspaceNotFound
     * @throws OwnerRequired
     */
    public function handle(WorkspaceId $workspaceId, UserId $owner): void
    {
        $workspace = $this->workspaces->find($workspaceId);

        if ($workspace === null || ! $workspace->hasMember($owner)) {
            throw new WorkspaceNotFound($workspaceId);
        }

        $workspace->ensureOwner($owner);

        dispatch(new ExportWorkspace($this->exports->start($workspaceId->value, $owner->value)));
    }
}
