<?php

namespace App\Identity\Infrastructure;

use App\Identity\Domain\Role;
use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Persists the Workspace aggregate with the query builder: no Eloquent model
 * stands between the aggregate and its tables (ADR-0005).
 */
final readonly class DatabaseWorkspaceRepository implements WorkspaceRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function nextIdentity(): WorkspaceId
    {
        return WorkspaceId::fromString(Str::uuid7()->toString());
    }

    public function find(WorkspaceId $id): ?Workspace
    {
        return $this->load($id, lock: false);
    }

    public function findForUpdate(WorkspaceId $id): ?Workspace
    {
        return $this->load($id, lock: true);
    }

    private function load(WorkspaceId $id, bool $lock): ?Workspace
    {
        /** @var object{name: string}|null $row */
        $row = $this->db->table('workspaces')->where('id', $id->value)->when($lock, fn ($query) => $query->lockForUpdate())->first(['name']);

        if ($row === null) {
            return null;
        }

        $members = [];

        /** @var object{user_id: int, role: string} $member */
        foreach ($this->db->table('workspace_members')->where('workspace_id', $id->value)->get(['user_id', 'role']) as $member) {
            $members[(int) $member->user_id] = Role::from($member->role);
        }

        return Workspace::reconstitute($id, $row->name, $members);
    }

    public function delete(WorkspaceId $id): void
    {
        // Every tenant-owned table references the Workspace with a cascading
        // foreign key (ADR-0002); users' current Workspace is set to null.
        $this->db->table('workspaces')->where('id', $id->value)->delete();
    }

    public function save(Workspace $workspace): void
    {
        $now = now();

        $this->db->transaction(function () use ($workspace, $now): void {
            $this->db->table('workspaces')->upsert(
                [['id' => $workspace->id->value, 'name' => $workspace->name(), 'created_at' => $now, 'updated_at' => $now]],
                ['id'],
                ['name', 'updated_at'],
            );

            $members = [];

            foreach ($workspace->members() as $userId => $role) {
                $members[] = [
                    'workspace_id' => $workspace->id->value,
                    'user_id' => $userId,
                    'role' => $role->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $this->db->table('workspace_members')
                ->where('workspace_id', $workspace->id->value)
                ->whereNotIn('user_id', array_keys($workspace->members()))
                ->delete();

            $this->db->table('workspace_members')->upsert($members, ['workspace_id', 'user_id'], ['role', 'updated_at']);
        });
    }
}
