<?php

namespace App\Identity\Application;

use App\Identity\Domain\OwnerRequired;
use App\Identity\Domain\UserId;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use App\Identity\Infrastructure\WorkspaceExports;
use App\Models\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;

/**
 * An Owner deletes the Workspace and everything in it: Bookmarks with their
 * Content, Digests, Chunks and stored files, Templates, Provider
 * Credentials, invitations, Usage and memberships. Its Members keep their
 * other Workspaces; one whose current Workspace it was moves to another one,
 * or to a new personal Workspace when they have none left.
 */
final readonly class DeleteWorkspace
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private Dispatcher $events,
        private ConnectionInterface $db,
        private StartPersonalWorkspace $startPersonalWorkspace,
        private WorkspaceExports $exports,
    ) {}

    /**
     * @throws WorkspaceNotFound
     * @throws OwnerRequired
     */
    public function handle(WorkspaceId $workspaceId, User $owner): void
    {
        $workspace = $this->workspaces->find($workspaceId) ?? throw new WorkspaceNotFound($workspaceId);

        if (! $workspace->hasMember(new UserId($owner->id))) {
            throw new WorkspaceNotFound($workspaceId);
        }

        $workspace->ensureOwner(new UserId($owner->id));

        // Each context removes its Bookmarks' data and stored files first.
        $this->events->dispatch(new WorkspaceDeleting($workspaceId->value));
        $this->exports->forgetWorkspace($workspaceId->value);

        $this->db->transaction(function () use ($workspaceId, $workspace): void {
            $this->workspaces->delete($workspaceId);

            foreach (array_keys($workspace->members()) as $userId) {
                $this->moveToAnotherWorkspace($userId);
            }
        });
    }

    private function moveToAnotherWorkspace(int $userId): void
    {
        $user = User::query()->find($userId);

        if ($user === null || $user->current_workspace_id !== null) {
            return;
        }

        $next = $this->db->table('workspace_members')
            ->where('user_id', $userId)
            ->orderBy('created_at')
            ->value('workspace_id');

        if (is_string($next)) {
            $user->forceFill(['current_workspace_id' => $next])->save();

            return;
        }

        $this->startPersonalWorkspace->handle($user);
    }
}
