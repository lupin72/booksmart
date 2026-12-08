<?php

namespace App\Identity;

use App\Identity\Domain\WorkspaceId;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\ConnectionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The Workspace the authenticated user is working in: the one value every
 * tenant-owned read and write is scoped by (ADR-0002).
 *
 * Inject it (it is request-scoped) and filter by `id()`; never take a
 * Workspace id from request input to scope a query.
 */
final class CurrentWorkspace
{
    private ?WorkspaceId $verified = null;

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @throws AccessDeniedHttpException when there is no user or they are not a Member of their current Workspace
     */
    public function id(): WorkspaceId
    {
        $user = $this->auth->guard()->user();

        if (! $user instanceof User || $user->current_workspace_id === null) {
            throw new AccessDeniedHttpException('There is no current Workspace.');
        }

        if ($this->verified?->value === $user->current_workspace_id) {
            return $this->verified;
        }

        $isMember = $this->db->table('workspace_members')
            ->where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id)
            ->exists();

        if (! $isMember) {
            throw new AccessDeniedHttpException('The user is not a Member of their current Workspace.');
        }

        return $this->verified = WorkspaceId::fromString($user->current_workspace_id);
    }
}
