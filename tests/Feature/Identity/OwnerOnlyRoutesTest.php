<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

/*
| Every Owner-only route (Templates, Provider Credentials, Plugin settings,
| invitations, Members, Usage) is listed here and refused to Members.
| Tickets adding such a route put it behind the `owner` middleware and add it
| to this dataset.
*/

dataset('owner-only routes', [
    'Members page' => fn () => ['get', route('members.index'), []],
    'change a role' => fn () => ['patch', route('members.update', ownerOnlyTarget()['grace']->id), ['role' => 'member']],
    'remove a Member' => fn () => ['delete', route('members.destroy', ownerOnlyTarget()['grace']->id), []],
    'invite' => fn () => ['post', route('invitations.store'), ['email' => 'new@example.com', 'role' => 'owner']],
    'revoke an invitation' => fn () => ['delete', route('invitations.destroy', ownerOnlyTarget()['invitation']), []],
    'Templates page' => fn () => ['get', route('templates.index'), []],
    'edit a Template' => fn () => ['put', route('templates.update', 'article'), ['instructions' => 'Member wording.', 'customFields' => []]],
    'change the Workspace Language' => fn () => ['put', route('workspace-language.update'), ['language' => 'fr']],
    'Reprocess out-of-date Bookmarks' => fn () => ['post', route('templates.reprocess'), []],
    'Provider Credentials page' => fn () => ['get', route('provider-credentials.index'), []],
    'save Provider Credentials' => fn () => ['put', route('provider-credentials.update', 'anthropic'), ['key' => 'sk-member-key']],
    'remove Provider Credentials' => fn () => ['delete', route('provider-credentials.destroy', 'anthropic'), []],
    'Usage page' => fn () => ['get', route('usage.index'), []],
    'Plugins page' => fn () => ['get', route('plugins.index'), []],
    'enable a Plugin' => fn () => ['put', route('plugins.enabled.update', 'fixture'), ['enabled' => true]],
    'configure a Plugin' => fn () => ['put', route('plugins.settings.update', 'fixture'), ['settings' => ['greeting' => 'Member wording.']]],
    'download a Plugin export' => fn () => ['get', route('plugins.exports.download', ['export-markdown', 'obsidian']), []],
    'Workspace page' => fn () => ['get', route('workspace.edit'), []],
    'export the Workspace' => fn () => ['post', route('workspace.export'), []],
    'delete the Workspace' => fn () => ['delete', route('workspace.destroy'), ['password' => 'password']],
]);

/**
 * A team Workspace owned by Grace with Ada as a Member (current) and one pending invitation.
 *
 * @return array{grace: User, ada: User, invitation: string}
 */
function ownerOnlyTarget(): array
{
    static $target = null;
    static $test = null;

    if ($test === test() && $target !== null) {
        return $target;
    }

    $grace = User::factory()->create(['name' => 'Grace']);
    $ada = User::factory()->create(['name' => 'Ada']);
    $team = WorkspaceFixture::personalOf($grace)->addMember($ada);
    $ada->forceFill(['current_workspace_id' => $team->id->value])->save();

    Notification::fake();
    test()->actingAs($grace)->post(route('invitations.store'), ['email' => 'pending@example.com', 'role' => 'member']);

    $invitation = null;
    test()->get(route('members.index'))->assertInertia(function (Assert $page) use (&$invitation) {
        $invitation = $page->toArray()['props']['invitations'][0]['id'];
    });

    $test = test();

    return $target = ['grace' => $grace, 'ada' => $ada, 'invitation' => (string) $invitation];
}

test('Members are refused Owner-only routes', function (array $request) {
    [$method, $uri, $data] = $request;
    ['grace' => $grace, 'ada' => $ada] = ownerOnlyTarget();
    Notification::fake();

    $this->actingAs($ada)->json($method, $uri, $data)->assertForbidden();

    Notification::assertNothingSent();
    $this->actingAs($grace)->get(route('members.index'))->assertInertia(fn (Assert $page) => $page
        ->has('members', 2)
        ->where('members.1.name', 'Grace')
        ->where('members.1.role', 'owner')
        ->has('invitations', 1)
        ->where('invitations.0.email', 'pending@example.com')
    );
    $this->actingAs($grace)->get(route('provider-credentials.index'))->assertInertia(fn (Assert $page) => $page
        ->where('providers.0.configured', false)
    );
})->with('owner-only routes');
