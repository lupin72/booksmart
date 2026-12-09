<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ApiTokens;
use Tests\Support\WorkspaceFixture;

const EXTENSION_REDIRECT = 'https://abcdefghijklmnop.chromiumapp.org/connected';

/**
 * @return array<string, string>
 */
function connectRequest(array $overrides = []): array
{
    return [...['client' => 'Booksmart for Chrome', 'redirect_uri' => EXTENSION_REDIRECT, 'state' => 'st4te-123'], ...$overrides];
}

/**
 * @return array<string, string>
 */
function fragmentOf(string $location): array
{
    parse_str((string) parse_url($location, PHP_URL_FRAGMENT), $values);

    /** @var array<string, string> $values */
    return $values;
}

test('a guest asked to connect an extension signs in first', function () {
    $this->get(route('connect-extension.show', connectRequest()))->assertRedirect(route('login'));
});

test('the Member sees which client asks for which access, in which Workspace', function () {
    $member = User::factory()->create();
    $workspace = WorkspaceFixture::personalOf($member);

    $this->actingAs($member)
        ->get(route('connect-extension.show', connectRequest()))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('connect-extension')
            ->where('client', 'Booksmart for Chrome')
            ->where('workspace', $workspace->name)
            ->where('redirectHost', 'abcdefghijklmnop.chromiumapp.org')
            ->where('abilities', ['Capture Bookmarks'])
        );
});

test('after approval the client receives a Capture-only API Token without copy-pasting', function () {
    Http::fake(['https://captured.example/*' => Http::response('<html><body><article><p>'.str_repeat('Some readable words here. ', 20).'</p></article></body></html>', 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake([['summary' => 'S', 'key_points' => ['K'], 'suggested_tags' => ['t'], 'content_type' => 'article', 'estimated_minutes' => 1]]);
    $member = User::factory()->create();

    $response = $this->actingAs($member)->post(route('connect-extension.approve'), connectRequest());

    $location = (string) $response->assertRedirect()->headers->get('Location');
    expect(strtok($location, '#'))->toBe(EXTENSION_REDIRECT);
    $fragment = fragmentOf($location);
    expect($fragment['state'])->toBe('st4te-123');

    ApiTokens::client($fragment['token'])->postJson('/api/v1/bookmarks', ['url' => 'https://captured.example/page'])->assertCreated();
    ApiTokens::client($fragment['token'])->getJson('/api/v1/bookmarks')->assertForbidden();
    ApiTokens::client($fragment['token'])->getJson('/api/v1/token')
        ->assertOk()
        ->assertJsonPath('data.abilities', ['bookmarks:capture'])
        ->assertJsonPath('data.workspace.name', WorkspaceFixture::personalOf($member)->name);

    $this->actingAs($member)->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page
        ->has('tokens', 1)
        ->where('tokens.0.name', 'Booksmart for Chrome')
        ->where('newToken', null)
    );
});

test('when the Member declines, the client is told so and no token is created', function () {
    $member = User::factory()->create();

    $location = (string) $this->actingAs($member)
        ->post(route('connect-extension.deny'), connectRequest())
        ->assertRedirect()
        ->headers->get('Location');

    expect(fragmentOf($location))->toBe(['error' => 'access_denied', 'state' => 'st4te-123']);

    $this->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page->has('tokens', 0));
});

test('a token is only ever sent to an extension address', function (string $redirectUri) {
    $member = User::factory()->create();

    $this->actingAs($member)->get(route('connect-extension.show', connectRequest(['redirect_uri' => $redirectUri])))->assertBadRequest();
    $this->post(route('connect-extension.approve'), connectRequest(['redirect_uri' => $redirectUri]))->assertBadRequest();

    $this->get(route('api-tokens.index'))->assertInertia(fn (Assert $page) => $page->has('tokens', 0));
})->with([
    'another website' => ['https://evil.example/steal'],
    'look-alike path' => ['https://evil.example/x.chromiumapp.org/'],
    'look-alike host' => ['https://chromiumapp.org.evil.example/'],
    'plain http' => ['http://abcdefghijklmnop.chromiumapp.org/connected'],
    'credentials in the address' => ['https://user@abcdefghijklmnop.chromiumapp.org/'],
    'fragment already set' => ['https://abcdefghijklmnop.chromiumapp.org/connected#x'],
    'not an address' => ['javascript:alert(1)'],
]);

test('installations can allow other extension addresses', function () {
    config(['booksmart.api.connect_redirect_hosts' => ['*.extensions.example.org']]);
    $member = User::factory()->create();

    $this->actingAs($member)
        ->get(route('connect-extension.show', connectRequest(['redirect_uri' => 'https://my-ext.extensions.example.org/done'])))
        ->assertOk();
    $this->get(route('connect-extension.show', connectRequest()))->assertBadRequest();
});
