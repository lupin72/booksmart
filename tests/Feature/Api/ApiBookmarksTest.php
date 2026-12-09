<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Identity\Domain\Role;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\ApiTokens;
use Tests\Support\WorkspaceFixture;

/**
 * Capture a page through the API and process it to Ready; returns its id.
 */
function apiCaptureReady(string $token, string $url, string $title, string $tag): string
{
    Http::fake([$url => fn () => Http::response(
        "<html lang=\"en\"><head><title>{$title}</title></head><body><article><h1>{$title}</h1><p>".str_repeat("{$title} is a paragraph long enough to read. ", 10).'</p></article></body></html>',
        200,
        ['Content-Type' => 'text/html'],
    )]);
    DigestAgent::fake([[
        'summary' => "{$title} summary",
        'key_points' => ["{$title} point"],
        'suggested_tags' => [$tag],
        'content_type' => 'article',
        'estimated_minutes' => 2,
    ]]);

    return (string) ApiTokens::client($token)->postJson('/api/v1/bookmarks', ['url' => $url])->assertCreated()->json('data.id');
}

test('the API lists the Workspace\'s Bookmarks newest first, a page at a time', function () {
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture', 'bookmarks:read']);
    $this->travelTo(now()->subMinutes(3));
    apiCaptureReady($token, 'https://one.example/a', 'First page', 'one');
    $this->travelBack();
    $this->travelTo(now()->subMinutes(2));
    apiCaptureReady($token, 'https://two.example/b', 'Second page', 'two');
    $this->travelBack();
    apiCaptureReady($token, 'https://three.example/c', 'Third page', 'three');

    ApiTokens::client($token)->getJson('/api/v1/bookmarks?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.title', 'Third page')
        ->assertJsonPath('data.0.tags', ['three'])
        ->assertJsonPath('data.0.processing.state', 'ready')
        ->assertJsonPath('data.1.title', 'Second page')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.perPage', 2)
        ->assertJsonPath('meta.lastPage', 2);

    ApiTokens::client($token)->getJson('/api/v1/bookmarks?per_page=2&page=2')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'First page');
});

test('the API detail of a Bookmark carries its metadata, Content and Digest', function () {
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture', 'bookmarks:read']);
    $id = apiCaptureReady($token, 'https://detail.example/page', 'Detailed page', 'detail');

    ApiTokens::client($token)->getJson("/api/v1/bookmarks/{$id}")
        ->assertOk()
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('data.url', 'https://detail.example/page')
        ->assertJsonPath('data.language', 'en')
        ->assertJsonPath('data.tags', ['detail'])
        ->assertJsonPath('data.userTags', [])
        ->assertJsonPath('data.content', fn (string $content) => str_contains($content, 'Detailed page is a paragraph'))
        ->assertJsonPath('data.digest.keyPoints', ['Detailed page point'])
        ->assertJsonPath('data.digest.estimatedMinutes', 2);
});

test('tag edits through the API make User Tags and remove tags', function () {
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture', 'bookmarks:read', 'bookmarks:tag']);
    $id = apiCaptureReady($token, 'https://tags.example/page', 'Tagged page', 'suggested-one');

    ApiTokens::client($token)->postJson("/api/v1/bookmarks/{$id}/tags", ['tag' => 'Rivers'])
        ->assertOk()
        ->assertJsonPath('data.tags', ['rivers', 'suggested-one'])
        ->assertJsonPath('data.userTags', ['rivers']);

    ApiTokens::client($token)->deleteJson("/api/v1/bookmarks/{$id}/tags/suggested-one")
        ->assertOk()
        ->assertJsonPath('data.tags', ['rivers']);

    ApiTokens::client($token)->postJson("/api/v1/bookmarks/{$id}/tags", ['tag' => ''])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['fields' => ['tag']]]);
});

test('a Bookmark is deleted for good through the API', function () {
    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture', 'bookmarks:read', 'bookmarks:delete']);
    $id = apiCaptureReady($token, 'https://gone.example/page', 'Gone page', 'gone');

    ApiTokens::client($token)->deleteJson("/api/v1/bookmarks/{$id}")->assertNoContent();

    ApiTokens::client($token)->getJson("/api/v1/bookmarks/{$id}")->assertNotFound();
    ApiTokens::client($token)->getJson('/api/v1/bookmarks')->assertJsonCount(0, 'data');
    ApiTokens::client($token)->deleteJson("/api/v1/bookmarks/{$id}")->assertNotFound();
});

test('each endpoint needs its ability', function (array $abilities, string $method, string $path, array $body = []) {
    $member = User::factory()->create();
    $setup = ApiTokens::for($member, ['bookmarks:capture'], 'setup');
    $id = apiCaptureReady($setup, 'https://abilities.example/page', 'Ability page', 'kept');
    $token = ApiTokens::for($member, $abilities);

    ApiTokens::client($token)->json($method, str_replace('{id}', $id, $path), $body)
        ->assertForbidden()
        ->assertJsonPath('error.code', 'missing_ability');
})->with([
    'capture needs bookmarks:capture' => [['bookmarks:read', 'bookmarks:tag'], 'POST', '/api/v1/bookmarks', ['url' => 'https://new.example/']],
    'list needs bookmarks:read' => [['bookmarks:capture'], 'GET', '/api/v1/bookmarks'],
    'detail needs bookmarks:read' => [['bookmarks:capture', 'bookmarks:tag'], 'GET', '/api/v1/bookmarks/{id}'],
    'tagging needs bookmarks:tag' => [['bookmarks:read'], 'POST', '/api/v1/bookmarks/{id}/tags', ['tag' => 'x']],
    'untagging needs bookmarks:tag' => [['bookmarks:read'], 'DELETE', '/api/v1/bookmarks/{id}/tags/kept'],
    'deleting needs bookmarks:delete' => [['bookmarks:read', 'bookmarks:tag'], 'DELETE', '/api/v1/bookmarks/{id}'],
]);

test("the API never shows or touches another Workspace's Bookmarks", function () {
    $other = WorkspaceFixture::create('Mallory');
    $theirToken = ApiTokens::for($other->owner, ['bookmarks:capture']);
    $theirs = apiCaptureReady($theirToken, 'https://secret.example/plans', 'Mallory secret plans', 'mallory-only-tag');
    $other->remember('https://secret.example/plans', 'Mallory secret plans', 'mallory-only-tag', $theirs);

    $token = ApiTokens::for(User::factory()->create(), ['bookmarks:capture', 'bookmarks:read', 'bookmarks:tag', 'bookmarks:delete']);
    apiCaptureReady($token, 'https://ada.example/notes', 'Ada notes', 'engines');

    expect(ApiTokens::client($token)->getJson('/api/v1/bookmarks')->assertOk()->assertJsonCount(1, 'data'))->toHideWorkspace($other);

    foreach ([
        ['GET', "/api/v1/bookmarks/{$theirs}", []],
        ['POST', "/api/v1/bookmarks/{$theirs}/tags", ['tag' => 'hijacked']],
        ['DELETE', "/api/v1/bookmarks/{$theirs}/tags/mallory-only-tag", []],
        ['DELETE', "/api/v1/bookmarks/{$theirs}", []],
        ['GET', '/api/v1/bookmarks/not-a-uuid', []],
    ] as [$method, $path, $body]) {
        expect(ApiTokens::client($token)->json($method, $path, $body)
            ->assertNotFound()
            ->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'Not found.']]))
            ->toHideWorkspace($other);
    }

    ApiTokens::client($theirToken)->getJson('/api/v1/bookmarks')->assertForbidden();
    $mallory = ApiTokens::for($other->owner, ['bookmarks:read']);
    ApiTokens::client($mallory)->getJson("/api/v1/bookmarks/{$theirs}")
        ->assertJsonPath('data.tags', ['mallory-only-tag']);
});

test('an API Token acts in the Workspace it was created in, even after the Member switches Workspace', function () {
    $team = WorkspaceFixture::create('Team owner');
    $member = User::factory()->create();
    $team->addMember($member, Role::Member);
    $teamToken = ApiTokens::for($team->owner, ['bookmarks:capture']);
    apiCaptureReady($teamToken, 'https://team.example/doc', 'Team document', 'team');

    $personal = ApiTokens::for($member, ['bookmarks:read']);
    $this->actingAs($member)->put(route('current-workspace.update'), ['workspace' => $team->id->value]);

    ApiTokens::client($personal)->getJson('/api/v1/bookmarks')->assertOk()->assertJsonCount(0, 'data');
});

test('a token stops working in a Workspace its Member was removed from', function () {
    $team = WorkspaceFixture::create('Team owner');
    $member = User::factory()->create();
    $team->addMember($member, Role::Member);
    $this->actingAs($member)->put(route('current-workspace.update'), ['workspace' => $team->id->value]);
    $token = ApiTokens::for($member, ['bookmarks:read']);
    ApiTokens::client($token)->getJson('/api/v1/bookmarks')->assertOk();

    $this->actingAs($team->owner)->delete(route('members.destroy', $member->id))->assertSessionHasNoErrors();

    ApiTokens::client($token)->getJson('/api/v1/bookmarks')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
});
