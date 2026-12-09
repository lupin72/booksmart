<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

const SECRET_ANTHROPIC_KEY = 'sk-ant-api03-very-secret-workspace-key';

test('an Owner saves Provider Credentials and the page shows them as set without ever sending the key back', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner);

    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => SECRET_ANTHROPIC_KEY])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $page = $this->get(route('provider-credentials.index'));

    $page->assertInertia(fn (Assert $page) => $page
        ->component('settings/provider-credentials')
        ->where('providers.0.provider', 'anthropic')
        ->where('providers.0.configured', true)
        ->where('providers.1.provider', 'openai')
        ->where('providers.1.configured', false)
        ->where('providers.2.provider', 'groq')
        ->where('providers.2.configured', false)
    );
    expect($page->getContent())->not->toContain(SECRET_ANTHROPIC_KEY);
});

test('Provider Credentials are encrypted at rest', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('provider-credentials.update', 'openai'), ['key' => 'sk-openai-plain-text-key']);

    $stored = json_encode(DB::table('workspace_provider_credentials')->get(), JSON_THROW_ON_ERROR);
    expect($stored)->not->toContain('sk-openai-plain-text-key')
        ->and($stored)->toContain('openai');
});

test('an Owner replaces and removes Provider Credentials', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('provider-credentials.update', 'groq'), ['key' => 'gsk-first']);
    $this->put(route('provider-credentials.update', 'groq'), ['key' => 'gsk-second'])->assertSessionHasNoErrors();

    $this->get(route('provider-credentials.index'))->assertInertia(fn (Assert $page) => $page
        ->where('providers.2.provider', 'groq')
        ->where('providers.2.configured', true)
    );

    $this->delete(route('provider-credentials.destroy', 'groq'))->assertRedirect();

    $this->get(route('provider-credentials.index'))->assertInertia(fn (Assert $page) => $page
        ->where('providers.2.configured', false)
    );
});

test('a key is required and only known providers are accepted', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('provider-credentials.update', 'anthropic'), ['key' => '   '])->assertSessionHasErrors('key');
    $this->put('/settings/provider-credentials/mystery', ['key' => 'abc'])->assertNotFound();
});

test("another Workspace's Provider Credentials are not shown", function () {
    $other = WorkspaceFixture::create();
    $this->actingAs($other->owner)->put(route('provider-credentials.update', 'anthropic'), ['key' => SECRET_ANTHROPIC_KEY]);

    $this->actingAs(User::factory()->create())
        ->get(route('provider-credentials.index'))
        ->assertInertia(fn (Assert $page) => $page->where('providers.0.configured', false))
        ->assertDontSee(SECRET_ANTHROPIC_KEY);
});
