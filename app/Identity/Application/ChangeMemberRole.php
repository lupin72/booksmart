<?php

namespace App\Identity\Application;

use App\Identity\Domain\LastOwnerRequired;
use App\Identity\Domain\MemberNotFound;
use App\Identity\Domain\Role;
use App\Identity\Domain\UserId;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use Illuminate\Database\ConnectionInterface;

/**
 * An Owner makes a Member an Owner, or an Owner a Member.
 */
final readonly class ChangeMemberRole
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws MemberNotFound
     * @throws LastOwnerRequired
     */
    public function handle(WorkspaceId $workspaceId, UserId $member, Role $role): void
    {
        $this->db->transaction(function () use ($workspaceId, $member, $role): void {
            $workspace = $this->workspaces->findForUpdate($workspaceId) ?? throw new MemberNotFound;

            $workspace->changeRole($member, $role);

            $this->workspaces->save($workspace);
        });
    }
}
