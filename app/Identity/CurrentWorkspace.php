<?php

namespace App\Identity;

use App\Identity\Domain\Role;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Infrastructure\ApiToken;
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

    private ?Role $role = null;

    private ?int $verifiedFor = null;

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

        if (! $user instanceof User) {
            throw new AccessDeniedHttpException('There is no current Workspace.');
        }

        // An API Token acts in the Workspace it was issued for, whatever the
        // Member has open in the app.
        $token = $user->currentAccessToken();
        $workspaceId = $token instanceof ApiToken ? $token->workspace_id : $user->current_workspace_id;

        if ($workspaceId === null) {
            throw new AccessDeniedHttpException('There is no current Workspace.');
        }

        if ($this->verified?->value === $workspaceId && $this->verifiedFor === $user->id) {
            return $this->verified;
        }

        $role = $this->db->table('workspace_members')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->id)
            ->value('role');

        if (! is_string($role)) {
            throw new AccessDeniedHttpException('The user is not a Member of this Workspace.');
        }

        $this->role = Role::from($role);
        $this->verifiedFor = $user->id;

        return $this->verified = WorkspaceId::fromString($workspaceId);
    }

    /**
     * The user's role in the current Workspace.
     *
     * @throws AccessDeniedHttpException like id()
     */
    public function role(): Role
    {
        $this->id();

        assert($this->role !== null);

        return $this->role;
    }

    public function isOwner(): bool
    {
        return $this->role() === Role::Owner;
    }
}
