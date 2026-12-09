<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ArticlePage;
use Tests\Support\PdfPage;
use Tests\Support\StoredRows;
use Tests\Support\WorkspaceFixture;

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    DigestAgent::fake(fn () => [
        'summary' => 'Part of an archive about to be deleted.',
        'key_points' => ['It was here'],
        'suggested_tags' => ['archive'],
        'content_type' => 'article',
        'estimated_minutes' => 2,
    ]);
});

/**
 * Fills the acting user's current Workspace with one of everything a
 * Workspace keeps: Bookmarks (one PDF with a stored original), tags,
 * a Template revision, the Workspace Language, Provider Credentials and a
 * pending invitation.
 */
function fillWorkspace(string $prefix): void
{
    PdfPage::capture("https://{$prefix}.example/report.pdf", "{$prefix} report");
    $article = basename(ArticlePage::capture("https://{$prefix}.example/post", "{$prefix} post", ArticlePage::readableParagraphs("{$prefix} writes.")));
    test()->post(route('bookmarks.tags.store', $article), ['tag' => "{$prefix} tag"]);
    test()->put(route('templates.update', 'article'), ['instructions' => "{$prefix} wording.", 'customFields' => []]);
    test()->put(route('workspace-language.update'), ['language' => 'fr']);
    test()->put(route('provider-credentials.update', 'anthropic'), ['key' => "sk-{$prefix}-key"]);
    test()->post(route('invitations.store'), ['email' => "{$prefix}-invitee@example.com", 'role' => 'member']);
}

test('an Owner sees the Workspace data page to export or delete it', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('workspace.edit'))->assertInertia(fn (Assert $page) => $page->component('settings/workspace'));
});

test('an Owner deletes the Workspace with all its data, stored files and memberships', function () {
    $grace = User::factory()->create(['name' => 'Grace']);
    $ada = User::factory()->create(['name' => 'Ada']);
    $doomed = WorkspaceFixture::personalOf($grace)->addMember($ada);
    $this->actingAs($grace);
    fillWorkspace('doomed');
    expect(StoredRows::ofWorkspace($doomed->id->value))->toHaveKeys(['bookmarks', 'bookmark_originals', 'chunks', 'templates', 'workspace_provider_credentials', 'workspace_invitations', 'usage_records', 'workspace_members'])
        ->and(Storage::disk('local')->allFiles("workspaces/{$doomed->id->value}"))->not->toBe([]);

    // Ada's own Workspace, with data of its own, is not touched.
    $this->actingAs($ada);
    fillWorkspace('kept');
    $kept = WorkspaceFixture::personalOf($ada);
    $keptRows = StoredRows::ofWorkspace($kept->id->value);
    $keptFiles = Storage::disk('local')->allFiles("workspaces/{$kept->id->value}");

    $this->actingAs($grace)
        ->delete(route('workspace.destroy'), ['password' => 'password'])
        ->assertRedirect(route('dashboard'));

    expect(StoredRows::ofWorkspace($doomed->id->value))->toBe([])
        ->and(Storage::disk('local')->allFiles("workspaces/{$doomed->id->value}"))->toBe([])
        ->and(StoredRows::ofWorkspace($kept->id->value))->toBe($keptRows)
        ->and(Storage::disk('local')->allFiles("workspaces/{$kept->id->value}"))->toBe($keptFiles);

    // Ada keeps her own Workspace and the Bookmarks in it.
    $this->actingAs($ada->refresh())->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('workspaces', 1)
        ->where('currentWorkspace.id', $kept->id->value)
        ->has('bookmarks', 2)
    );
});

test('an Owner who had no other Workspace starts again in a new, empty personal Workspace', function () {
    $grace = User::factory()->create(['name' => 'Grace']);
    $doomed = WorkspaceFixture::personalOf($grace);
    $this->actingAs($grace);
    fillWorkspace('doomed');

    $this->delete(route('workspace.destroy'), ['password' => 'password'])->assertRedirect(route('dashboard'));

    $this->actingAs($grace->refresh())->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('workspaces', 1)
        ->where('currentWorkspace.role', 'owner')
        ->whereNot('currentWorkspace.id', $doomed->id->value)
        ->has('bookmarks', 0)
    );
});

test('an Owner who belongs to other Workspaces moves to one of them', function () {
    $grace = User::factory()->create(['name' => 'Grace']);
    $doomed = WorkspaceFixture::personalOf($grace);
    $team = WorkspaceFixture::create('Bob')->addMember($grace);
    $this->actingAs($grace);

    $this->delete(route('workspace.destroy'), ['password' => 'password']);

    $this->actingAs($grace->refresh())->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('workspaces', 1)
        ->where('currentWorkspace.id', $team->id->value)
        ->where('currentWorkspace.role', 'member')
    );
    expect(StoredRows::ofWorkspace($doomed->id->value))->toBe([]);
});

test('deleting a Workspace needs the Owner\'s password', function () {
    $grace = User::factory()->create();
    $workspace = WorkspaceFixture::personalOf($grace);
    $this->actingAs($grace);
    fillWorkspace('kept');
    $rows = StoredRows::ofWorkspace($workspace->id->value);

    $this->delete(route('workspace.destroy'), ['password' => 'wrong-password'])->assertSessionHasErrors('password');

    expect(StoredRows::ofWorkspace($workspace->id->value))->toBe($rows);
});
