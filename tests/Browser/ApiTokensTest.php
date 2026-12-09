<?php

use App\Models\User;
use Tests\Support\ApiTokens;

test('a Member creates an API Token, copies it once and revokes it', function () {
    $this->actingAs(User::factory()->create());

    $page = visit('/settings/api-tokens')
        ->fill('name', 'Reading script')
        ->click('#ability-bookmarks\:read')
        ->press('Create token')
        ->assertSee('Copy your new API Token now')
        ->assertSee('Reading script')
        ->assertSee('List and read Bookmarks');

    $token = (string) $page->value('[data-test="new-api-token"] input');
    ApiTokens::client($token)->getJson('/api/v1/bookmarks')->assertOk();
    ApiTokens::client($token)->postJson('/api/v1/bookmarks', ['url' => 'https://example.com/'])->assertForbidden();

    $page->script('window.confirm = () => true');
    $page->press('Revoke')
        ->assertSee('No API Tokens yet.');

    ApiTokens::client($token)->getJson('/api/v1/bookmarks')->assertUnauthorized();
});
