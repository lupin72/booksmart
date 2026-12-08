<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

test('a user with several memberships sees all their Workspaces with their role', function () {
    $ada = User::factory()->create(['name' => 'Ada']);
    WorkspaceFixture::create('Grace')->addMember($ada);

    $this->actingAs($ada)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('workspaces', 2)
            ->where('workspaces.0.name', "Ada's Workspace")
            ->where('workspaces.0.role', 'owner')
            ->where('workspaces.0.current', true)
            ->where('workspaces.1.name', "Grace's Workspace")
            ->where('workspaces.1.role', 'member')
            ->where('workspaces.1.current', false)
        );
});

test('a Member can switch the current Workspace', function () {
    $ada = User::factory()->create(['name' => 'Ada']);
    $team = WorkspaceFixture::create('Grace')->addMember($ada);

    $this->actingAs($ada)
        ->from(route('dashboard'))
        ->put(route('current-workspace.update'), ['workspace' => $team->id->value])
        ->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('currentWorkspace.id', $team->id->value)
            ->where('currentWorkspace.name', "Grace's Workspace")
            ->where('currentWorkspace.role', 'member')
        );
});

test('the Workspace switcher never exposes or switches to a Workspace the user is not a Member of', function () {
    $ada = User::factory()->create(['name' => 'Ada']);
    $mine = WorkspaceFixture::personalOf($ada);
    $other = WorkspaceFixture::create('Mallory');

    $this->actingAs($ada);

    expect($this->get(route('dashboard')))->toHideWorkspace($other);

    expect($this->put(route('current-workspace.update'), ['workspace' => $other->id->value])->assertNotFound())
        ->toHideWorkspace($other);

    expect($this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('currentWorkspace.id', $mine->id->value)
    ))->toHideWorkspace($other);
});

test('switching rejects a malformed Workspace id', function () {
    $this->actingAs(User::factory()->create())
        ->put(route('current-workspace.update'), ['workspace' => 'not-a-uuid'])
        ->assertNotFound();
});
