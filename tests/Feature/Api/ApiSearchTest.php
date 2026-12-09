<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Tests\Support\ApiTokens;
use Tests\Support\ArticlePage;
use Tests\Support\ConceptEmbeddings;
use Tests\Support\WorkspaceFixture;

beforeEach(function () {
    DigestAgent::fake(fn () => [
        'summary' => 'Notes from a page the Member saved.',
        'key_points' => ['One point'],
        'suggested_tags' => ['saved'],
        'content_type' => 'article',
        'estimated_minutes' => 3,
    ]);

    ConceptEmbeddings::fake([
        'speed' => ['faster', 'quicker', 'page weight', 'heavier', 'load time'],
        'bread' => ['sourdough', 'loaf', 'flour', 'oven'],
    ]);
});

test('API Search finds Bookmarks by meaning, with the best matching Chunk', function () {
    $member = User::factory()->create();
    $this->actingAs($member);
    ArticlePage::capture('https://fieldnotes.example/slow-web', 'The case for a slower web', [
        'A heavier page means a longer load time for everyone on slow networks.',
        'Set a budget for page weight and treat it as the number that matters most.',
    ]);
    ArticlePage::capture('https://bakery.example/sourdough', 'Baking your first sourdough', [
        'A sourdough loaf needs only flour, water, salt and a lively starter.',
        'Feed the starter the night before and bake the loaf in a very hot oven.',
    ]);
    $token = ApiTokens::for($member, ['search']);

    ApiTokens::client($token)->getJson('/api/v1/search?q='.urlencode('how can my site become quicker'))
        ->assertOk()
        ->assertJsonPath('query', 'how can my site become quicker')
        ->assertJsonPath('data.0.title', 'The case for a slower web')
        ->assertJsonPath('data.0.url', 'https://fieldnotes.example/slow-web')
        ->assertJsonPath('data.0.chunk', fn (?string $chunk) => str_contains((string) $chunk, 'longer load time'));
});

test("API Search needs the search ability and a query, and never finds another Workspace's Bookmarks", function () {
    $other = WorkspaceFixture::create('Mallory');
    $this->actingAs($other->owner);
    ArticlePage::capture('https://secret.example/bread', 'Mallory secret sourdough', [
        'Mallory bakes a sourdough loaf with flour from the secret mill.',
        'The oven is heated for an hour before the loaf goes in, every morning.',
    ]);
    $other->remember('https://secret.example/bread', 'Mallory secret sourdough', 'secret mill');

    $member = User::factory()->create();
    $token = ApiTokens::for($member, ['search']);

    expect(ApiTokens::client($token)->getJson('/api/v1/search?q=sourdough')->assertOk()->assertJsonCount(0, 'data'))
        ->toHideWorkspace($other);

    ApiTokens::client($token)->getJson('/api/v1/search')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed');

    ApiTokens::client(ApiTokens::for($member, ['bookmarks:read']))->getJson('/api/v1/search?q=bread')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'missing_ability');
});

test('API Search takes the Bookmark list filters', function () {
    $member = User::factory()->create();
    $this->actingAs($member);
    $weekend = basename(ArticlePage::capture('https://bakery.example/weekend-loaf', 'A weekend sourdough loaf', [
        'A sourdough loaf for the weekend needs flour, water, salt and a starter.',
        'Bake the loaf in a very hot oven on Saturday morning.',
    ]));
    ArticlePage::capture('https://bakery.example/weekday-loaf', 'A weekday sourdough loaf', [
        'A quicker sourdough loaf for weekdays uses more starter and less time.',
        'Bake the loaf in a very hot oven after work.',
    ]);
    $this->post(route('bookmarks.tags.store', $weekend), ['tag' => 'Weekend']);
    $this->put(route('bookmarks.favourite.store', $weekend));
    $token = ApiTokens::for($member, ['search']);

    expect(ApiTokens::client($token)->getJson('/api/v1/search?q=sourdough')->json('data'))->toHaveCount(2);

    foreach (['tag=weekend', 'favourite=1', 'state=ready&tag=weekend'] as $filter) {
        ApiTokens::client($token)->getJson("/api/v1/search?q=sourdough&{$filter}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'A weekend sourdough loaf');
    }

    ApiTokens::client($token)->getJson('/api/v1/search?q=sourdough&type=video')->assertOk()->assertJsonCount(0, 'data');
});
