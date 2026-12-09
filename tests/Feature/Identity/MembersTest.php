<?php

use App\Identity\Domain\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

test('Owners see the Members of their Workspace with their roles', function () {
    $grace = User::factory()->create(['name' => 'Grace', 'email' => 'grace@example.com']);
    WorkspaceFixture::personalOf($grace)->addMember(User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.com']));

    $this->actingAs($grace)->get(route('members.index'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/members')
        ->has('members', 2)
        ->where('members.0.name', 'Ada')
        ->where('members.0.email', 'ada@example.com')
        ->where('members.0.role', 'member')
        ->where('members.1.name', 'Grace')
        ->where('members.1.role', 'owner')
    );
});

test('an Owner can make a Member an Owner and back', function () {
    $grace = User::factory()->create(['name' => 'Grace']);
    $ada = User::factory()->create(['name' => 'Ada']);
    $team = WorkspaceFixture::personalOf($grace)->addMember($ada);

    $this->actingAs($grace)
        ->patch(route('members.update', $ada->id), ['role' => 'owner'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $this->actingAs($ada)
        ->put(route('current-workspace.update'), ['workspace' => $team->id->value]);
    $this->get(route('members.index'))->assertOk();

    $this->actingAs($grace)
        ->patch(route('members.update', $ada->id), ['role' => 'member'])
        ->assertSessionHasNoErrors();

    $this->actingAs($ada)->get(route('members.index'))->assertForbidden();
});

test('an Owner can remove a Member, who then loses access to the Workspace', function () {
    $grace = User::factory()->create(['name' => 'Grace']);
    $ada = User::factory()->create(['name' => 'Ada']);
    $team = WorkspaceFixture::personalOf($grace)->addMember($ada);
    $ada->forceFill(['current_workspace_id' => $team->id->value])->save();

    $this->actingAs($grace)
        ->delete(route('members.destroy', $ada->id))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $this->actingAs($ada->refresh());

    expect($this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('workspaces', 1)
        ->where('currentWorkspace.name', "Ada's Workspace")
    ))->toHideWorkspace($team);

    $this->put(route('current-workspace.update'), ['workspace' => $team->id->value])->assertNotFound();
});

test('the last Owner can be neither demoted nor removed', function () {
    $grace = User::factory()->create(['name' => 'Grace']);
    $ada = User::factory()->create(['name' => 'Ada']);
    WorkspaceFixture::personalOf($grace)->addMember($ada);

    $this->actingAs($grace);

    $this->patch(route('members.update', $grace->id), ['role' => 'member'])->assertSessionHasErrors('role');
    $this->delete(route('members.destroy', $grace->id))->assertSessionHasErrors('member');

    $this->get(route('members.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('members', 2)
        ->where('members.1.name', 'Grace')
        ->where('members.1.role', 'owner')
    );
});

test('an Owner can step down or leave while another Owner remains', function () {
    $grace = User::factory()->create(['name' => 'Grace']);
    $ada = User::factory()->create(['name' => 'Ada']);
    $team = WorkspaceFixture::personalOf($grace)->addMember($ada, Role::Owner);
    $ada->forceFill(['current_workspace_id' => $team->id->value])->save();

    $this->actingAs($grace)
        ->patch(route('members.update', $grace->id), ['role' => 'member'])
        ->assertSessionHasNoErrors();

    $this->actingAs($ada)->get(route('members.index'))->assertInertia(fn (Assert $page) => $page
        ->where('members.0.name', 'Ada')
        ->where('members.0.role', 'owner')
        ->where('members.1.name', 'Grace')
        ->where('members.1.role', 'member')
    );

    $this->delete(route('members.destroy', $ada->id))->assertSessionHasErrors('member');
});

test('Owners never see, change or remove Members of another Workspace', function () {
    $mallory = User::factory()->create(['name' => 'Mallory', 'email' => 'mallory@example.com']);
    $victim = User::factory()->create(['name' => 'Victim Person', 'email' => 'victim@example.com']);
    $other = WorkspaceFixture::personalOf($mallory)
        ->addMember($victim)
        ->remember('mallory@example.com', 'Victim Person', 'victim@example.com');

    $this->actingAs(User::factory()->create(['name' => 'Grace']));

    expect($this->get(route('members.index'))->assertOk())->toHideWorkspace($other);
    expect($this->patch(route('members.update', $victim->id), ['role' => 'owner'])->assertNotFound())->toHideWorkspace($other);
    expect($this->delete(route('members.destroy', $victim->id))->assertNotFound())->toHideWorkspace($other);
    $this->delete(route('members.destroy', $mallory->id))->assertNotFound();

    $this->actingAs($mallory)->get(route('members.index'))->assertInertia(fn (Assert $page) => $page
        ->has('members', 2)
        ->where('members.0.role', 'owner')
        ->where('members.1.name', 'Victim Person')
        ->where('members.1.role', 'member')
    );
});
