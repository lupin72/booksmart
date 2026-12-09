<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ApiTokens;
use Tests\Support\WorkspaceFixture;

test('a Member creates an API Token with abilities and sees its value only once', function () {
    $this->actingAs($member = User::factory()->create());

    $this->post(route('api-tokens.store'), ['name' => 'Reading script', 'abilities' => ['bookmarks:read']])
        ->assertRedirect(route('api-tokens.index'));

    $token = null;
    $this->get(route('api-tokens.index'))->assertInertia(function (Assert $page) use (&$token) {
        $page->component('settings/api-tokens')
            ->has('tokens', 1)
            ->where('tokens.0.name', 'Reading script')
            ->where('tokens.0.abilities', ['bookmarks:read'])
            ->where('tokens.0.lastUsedAt', null)
            ->where('newToken', function (string $value) use (&$token) {
                $token = $value;

                return $value !== '';
            });
    });

    $this->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page
        ->where('newToken', null)
        ->has('tokens', 1)
        ->missing('tokens.0.token')
    );

    ApiTokens::client($token)->getJson('/api/v1/bookmarks')->assertOk();

    $this->actingAs($member)->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page
        ->where('tokens.0.lastUsedAt', fn (?string $at) => $at !== null)
    );
});

test('a revoked API Token stops working at once', function () {
    $this->actingAs(User::factory()->create());
    $this->post(route('api-tokens.store'), ['name' => 'Old script', 'abilities' => ['bookmarks:read']]);
    $token = (string) session('apiToken');

    $this->delete(route('api-tokens.destroy', explode('|', $token)[0]))->assertRedirect(route('api-tokens.index'));

    $this->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page->has('tokens', 0));

    ApiTokens::client($token)->getJson('/api/v1/bookmarks')
        ->assertUnauthorized()
        ->assertExactJson(['error' => ['code' => 'unauthenticated', 'message' => 'Send a valid API Token as a Bearer token.']]);
});

test('API Tokens are personal: nobody else sees or revokes them', function () {
    $other = WorkspaceFixture::create('Mallory');
    $this->actingAs($other->owner)->post(route('api-tokens.store'), ['name' => 'Mallory private token', 'abilities' => ['bookmarks:read']]);
    $theirs = (string) session('apiToken');
    $other->remember('Mallory private token');

    $this->actingAs(User::factory()->create());

    expect($this->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page->has('tokens', 0)))
        ->toHideWorkspace($other);

    $this->delete(route('api-tokens.destroy', explode('|', $theirs)[0]))->assertNotFound();

    ApiTokens::client($theirs)->getJson('/api/v1/bookmarks')->assertOk();
});

test('an API Token needs a name and known abilities', function (array $input, string $field) {
    $this->actingAs(User::factory()->create());

    $this->from(route('api-tokens.index'))
        ->post(route('api-tokens.store'), $input)
        ->assertRedirect(route('api-tokens.index'))
        ->assertSessionHasErrors($field);
})->with([
    'no name' => [['name' => '', 'abilities' => ['bookmarks:read']], 'name'],
    'no abilities' => [['name' => 'Script', 'abilities' => []], 'abilities'],
    'unknown ability' => [['name' => 'Script', 'abilities' => ['*']], 'abilities.0'],
]);
