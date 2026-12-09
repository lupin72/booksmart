<?php

use App\Identity\Infrastructure\InvitationNotification;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

/**
 * Invites $email to the Owner's current Workspace and returns the link from the email.
 */
function invite(User $owner, string $email, string $role = 'member'): string
{
    Notification::fake();

    test()->actingAs($owner)
        ->post(route('invitations.store'), ['email' => $email, 'role' => $role])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $link = null;

    Notification::assertSentTo(new AnonymousNotifiable, InvitationNotification::class, function (InvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$link) {
        $link = $notification->link;

        return $notifiable->routes['mail'] === mb_strtolower($email);
    });

    auth()->guard('web')->logout();

    return (string) $link;
}

test('an invitee without an account joins by accepting the invitation, even with registration closed', function () {
    config(['booksmart.edition' => 'self-hosted']);
    $grace = User::factory()->create(['name' => 'Grace']);
    $team = WorkspaceFixture::personalOf($grace);

    $link = invite($grace, 'ada@example.com', 'member');

    $this->get(route('register'))->assertNotFound();

    $this->get($link)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/accept-invitation')
        ->where('invitation.workspace', "Grace's Workspace")
        ->where('invitation.email', 'ada@example.com')
        ->where('invitation.role', 'member')
        ->where('invitation.hasAccount', false)
    );

    $this->post($link, ['name' => 'Ada', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.email', 'ada@example.com')
        ->where('auth.user.is_instance_admin', false)
        ->where('currentWorkspace.id', $team->id->value)
        ->where('currentWorkspace.role', 'member')
    );
});

test('an invitee with an account logs in, accepts, and keeps their other Workspaces', function () {
    $grace = User::factory()->create(['name' => 'Grace']);
    $team = WorkspaceFixture::personalOf($grace);
    User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.com']);

    $link = invite($grace, 'Ada@Example.com', 'owner');

    $this->get($link)->assertInertia(fn (Assert $page) => $page
        ->where('invitation.hasAccount', true)
        ->where('signedInAs', null)
    );

    $this->post($link)->assertRedirect(route('login'));
    expect(User::query()->where('email', 'ada@example.com')->count())->toBe(1);

    $this->post(route('login.store'), ['email' => 'ada@example.com', 'password' => 'password'])
        ->assertRedirect($link);

    $this->post($link)->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('workspaces', 2)
        ->where('currentWorkspace.id', $team->id->value)
        ->where('currentWorkspace.role', 'owner')
    );
});

test('an invitation link works only once', function () {
    $grace = User::factory()->create();
    $link = invite($grace, 'ada@example.com');

    $this->post($link, ['name' => 'Ada', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertRedirect(route('dashboard'));
    auth()->guard('web')->logout();

    $this->get($link)->assertNotFound();
    $this->post($link, ['name' => 'Mallory', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertNotFound();
    expect(User::query()->where('name', 'Mallory')->exists())->toBeFalse();
});

test('an invitation link expires', function () {
    config(['booksmart.invitations.expire_after_days' => 7]);
    $grace = User::factory()->create();
    $link = invite($grace, 'ada@example.com');

    $this->travel(7)->days();
    $this->travel(1)->minute();

    $this->get($link)->assertNotFound();
    $this->post($link, ['name' => 'Ada', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertNotFound();
    $this->assertGuest();
});

test('an unknown invitation link is not found', function () {
    $this->get(route('invitations.show', 'not-a-real-token'))->assertNotFound();
    $this->post(route('invitations.accept', 'not-a-real-token'))->assertNotFound();
});

test('an invitation cannot be accepted by a different signed-in user', function () {
    $grace = User::factory()->create();
    $team = WorkspaceFixture::personalOf($grace);
    $link = invite($grace, 'ada@example.com');
    $mallory = User::factory()->create(['email' => 'mallory@example.com']);

    $this->actingAs($mallory)->post($link)->assertForbidden();

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('workspaces', 1));
    $this->put(route('current-workspace.update'), ['workspace' => $team->id->value])->assertNotFound();
});

test('inviting someone who is already a Member is refused', function () {
    $grace = User::factory()->create();
    WorkspaceFixture::personalOf($grace)->addMember(User::factory()->create(['email' => 'ada@example.com']));
    Notification::fake();

    $this->actingAs($grace)
        ->post(route('invitations.store'), ['email' => 'ada@example.com', 'role' => 'member'])
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

test('inviting rejects an invalid email or role', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('invitations.store'), ['email' => 'not-an-email', 'role' => 'admin'])
        ->assertSessionHasErrors(['email', 'role']);
});

test('inviting the same email again replaces the earlier link', function () {
    $grace = User::factory()->create();
    $first = invite($grace, 'ada@example.com');
    $second = invite($grace, 'ada@example.com', 'owner');

    $this->get($first)->assertNotFound();
    $this->get($second)->assertOk();
});

/**
 * The id of the first pending invitation on the Members page of $owner's current Workspace.
 */
function firstPendingInvitationId(User $owner): string
{
    $id = null;

    test()->actingAs($owner)->get(route('members.index'))->assertInertia(function (Assert $page) use (&$id) {
        $id = $page->toArray()['props']['invitations'][0]['id'];
    });

    return (string) $id;
}

test('Owners see pending invitations and can revoke them', function () {
    $grace = User::factory()->create();
    $link = invite($grace, 'ada@example.com');

    $this->actingAs($grace)->get(route('members.index'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/members')
        ->has('invitations', 1)
        ->where('invitations.0.email', 'ada@example.com')
        ->where('invitations.0.role', 'member')
    );

    $this->delete(route('invitations.destroy', firstPendingInvitationId($grace)))->assertRedirect();

    $this->get(route('members.index'))->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
    auth()->guard('web')->logout();
    $this->get($link)->assertNotFound();
});

test('Owners never see or revoke another Workspace\'s invitations', function () {
    $mallory = User::factory()->create(['name' => 'Mallory']);
    $other = WorkspaceFixture::personalOf($mallory)->remember('victim@example.com');
    $link = invite($mallory, 'victim@example.com');
    $invitationId = firstPendingInvitationId($mallory);
    auth()->guard('web')->logout();

    $this->actingAs(User::factory()->create(['name' => 'Grace']));

    expect($this->get(route('members.index'))->assertOk())->toHideWorkspace($other);
    expect($this->delete(route('invitations.destroy', $invitationId))->assertNotFound())->toHideWorkspace($other);
    $this->delete(route('invitations.destroy', 'not-a-uuid'))->assertNotFound();

    auth()->guard('web')->logout();
    $this->get($link)->assertOk();
});
