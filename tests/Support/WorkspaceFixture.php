<?php

namespace Tests\Support;

use App\Identity\Domain\Role;
use App\Identity\Domain\UserId;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Domain\WorkspaceRepository;
use App\Models\User;

/**
 * A Workspace set up for a test, together with the values that identify its
 * data. `toHideWorkspace()` checks that none of those values reach a user of
 * another Workspace.
 *
 * Later tickets call `remember()` with the data they create in the Workspace
 * (Bookmark titles, URLs, tags, Notes...) so the same isolation check covers it.
 */
final class WorkspaceFixture
{
    /** @var list<string> */
    private array $markers = [];

    private function __construct(
        public readonly WorkspaceId $id,
        public readonly string $name,
        public readonly User $owner,
    ) {
        $this->remember($id->value, $name);
    }

    /**
     * The personal Workspace a user got when they were created.
     */
    public static function personalOf(User $user): self
    {
        $workspace = app(WorkspaceRepository::class)->find(WorkspaceId::fromString((string) $user->current_workspace_id));

        assert($workspace !== null, "User [{$user->id}] has no personal Workspace.");

        return new self($workspace->id, $workspace->name(), $user);
    }

    /**
     * A Workspace owned by a fresh user, unrelated to anything else in the test.
     */
    public static function create(string $ownerName = 'Someone Else'): self
    {
        return self::personalOf(User::factory()->create(['name' => $ownerName]));
    }

    public function addMember(User $user, Role $role = Role::Member): self
    {
        $repository = app(WorkspaceRepository::class);
        $workspace = $repository->find($this->id);

        assert($workspace !== null);

        $workspace->addMember(new UserId($user->id), $role);
        $repository->save($workspace);

        return $this;
    }

    /**
     * Record values that belong to this Workspace and must never be shown to another one.
     */
    public function remember(string ...$markers): self
    {
        array_push($this->markers, ...$markers);

        return $this;
    }

    /**
     * @return list<string>
     */
    public function markers(): array
    {
        return $this->markers;
    }
}
