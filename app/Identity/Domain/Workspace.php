<?php

namespace App\Identity\Domain;

use InvalidArgumentException;

/**
 * The Workspace aggregate: the tenant and its Members (ADR-0002, ADR-0005).
 *
 * Plain PHP with no framework dependency. Loaded and saved only through a
 * WorkspaceRepository; reads that only display Workspaces query the database
 * directly instead of loading this aggregate.
 */
final class Workspace
{
    /**
     * @param  array<int, Role>  $members  Role keyed by user id
     */
    private function __construct(
        public readonly WorkspaceId $id,
        private string $name,
        private array $members,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A Workspace needs a name.');
        }

        if (! in_array(Role::Owner, $members, true)) {
            throw new InvalidArgumentException('A Workspace needs at least one Owner.');
        }
    }

    /**
     * The Workspace every user gets when signing up, owned by that user.
     */
    public static function startPersonal(WorkspaceId $id, UserId $owner, string $ownerName): self
    {
        return new self($id, "{$ownerName}'s Workspace", [$owner->value => Role::Owner]);
    }

    /**
     * Rebuild a Workspace from storage. Only repositories call this.
     *
     * @param  array<int, Role>  $members  Role keyed by user id
     */
    public static function reconstitute(WorkspaceId $id, string $name, array $members): self
    {
        return new self($id, $name, $members);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function addMember(UserId $user, Role $role): void
    {
        if ($this->hasMember($user)) {
            throw new InvalidArgumentException("User [{$user->value}] is already a Member of Workspace [{$this->id}].");
        }

        $this->members[$user->value] = $role;
    }

    public function hasMember(UserId $user): bool
    {
        return isset($this->members[$user->value]);
    }

    /**
     * @return array<int, Role> Role keyed by user id
     */
    public function members(): array
    {
        return $this->members;
    }
}
