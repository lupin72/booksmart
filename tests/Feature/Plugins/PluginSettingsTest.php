<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Booksmart\Plugins\Fixture\ReceivedEvents;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

const PLUGIN_SECRET = 'fixture-token-very-secret';

beforeEach(function () {
    ReceivedEvents::$events = [];
});

test('Plugin settings are encrypted at rest and secret values are never sent back', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('plugins.settings.update', 'fixture'), ['settings' => [
        'greeting' => 'Plain greeting',
        'token' => PLUGIN_SECRET,
        'undeclared' => 'dropped',
    ]])->assertRedirect()->assertSessionHasNoErrors();

    $page = $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page
        ->where('plugins.0.settings.0.key', 'greeting')
        ->where('plugins.0.settings.0.value', 'Plain greeting')
        ->where('plugins.0.settings.0.configured', true)
        ->where('plugins.0.settings.1.key', 'token')
        ->where('plugins.0.settings.1.secret', true)
        ->where('plugins.0.settings.1.value', null)
        ->where('plugins.0.settings.1.configured', true)
    );
    expect($page->getContent())->not->toContain(PLUGIN_SECRET);

    $stored = json_encode(DB::table('workspace_plugins')->get(), JSON_THROW_ON_ERROR);
    expect($stored)->not->toContain(PLUGIN_SECRET)
        ->and($stored)->not->toContain('Plain greeting')
        ->and($stored)->not->toContain('dropped');
});

test('a blank secret keeps the saved one while a blank text setting clears it', function () {
    $this->actingAs(User::factory()->create());
    $this->put(route('plugins.settings.update', 'fixture'), ['settings' => ['greeting' => 'Hello', 'token' => PLUGIN_SECRET]]);

    $this->put(route('plugins.settings.update', 'fixture'), ['settings' => ['greeting' => '', 'token' => '']])->assertSessionHasNoErrors();

    $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page
        ->where('plugins.0.settings.0.configured', false)
        ->where('plugins.0.settings.1.configured', true)
    );
});

test('an Owner removes a saved secret, keeping the other settings', function () {
    $this->actingAs(User::factory()->create());
    $this->put(route('plugins.settings.update', 'fixture'), ['settings' => ['greeting' => 'Hello', 'token' => PLUGIN_SECRET]]);

    $this->put(route('plugins.settings.update', 'fixture'), ['settings' => ['greeting' => 'Hello', 'token' => ''], 'remove' => ['token']])
        ->assertSessionHasNoErrors();

    $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page
        ->where('plugins.0.settings.0.value', 'Hello')
        ->where('plugins.0.settings.1.configured', false)
    );
});

test("each Workspace's Plugin runs with that Workspace's own settings", function () {
    Http::fake(['https://fixture.example/*' => fn () => Http::response('<p>Shared page.</p>', 200, ['Content-Type' => 'text/html'])]);
    DigestAgent::fake(fn () => ['summary' => 'A shared page.', 'key_points' => ['Shared'], 'suggested_tags' => ['shared'], 'content_type' => 'post', 'estimated_minutes' => 1]);

    $other = WorkspaceFixture::create();
    $this->actingAs($other->owner);
    $this->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);
    $this->put(route('plugins.settings.update', 'fixture'), ['settings' => ['greeting' => 'Greetings from elsewhere.', 'token' => PLUGIN_SECRET]]);
    $other->remember('Greetings from elsewhere.', PLUGIN_SECRET);

    $this->actingAs(User::factory()->create());
    $this->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);
    $this->put(route('plugins.settings.update', 'fixture'), ['settings' => ['greeting' => 'Greetings from here.']]);

    $show = $this->post(route('bookmarks.store'), ['url' => 'https://fixture.example/shared'])->headers->get('Location');

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('content', 'Shared page. Greetings from here.'));
    expect($this->get(route('plugins.index')))->toHideWorkspace($other);
});

test('an unknown Plugin is not found', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('plugins.enabled.update', 'mystery'), ['enabled' => true])->assertNotFound();
    $this->put(route('plugins.settings.update', 'mystery'), ['settings' => []])->assertNotFound();
});

describe('on the SaaS', function () {
    beforeEach(fn () => config(['booksmart.edition' => 'saas']));

    test('a Plugin off the allow-list cannot be enabled', function () {
        config(['booksmart.plugins.saas_allowed' => ['export-markdown']]);
        $this->actingAs(User::factory()->create());

        $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page
            ->where('plugins.0.id', 'fixture')
            ->where('plugins.0.available', false)
        );

        $this->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true])->assertSessionHasErrors('enabled');

        $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page->where('plugins.0.enabled', false));
    });

    test('an allow-listed Plugin can be enabled', function () {
        config(['booksmart.plugins.saas_allowed' => ['fixture']]);
        $this->actingAs(User::factory()->create());

        $this->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true])->assertSessionHasNoErrors();

        $this->get(route('plugins.index'))->assertInertia(fn (Assert $page) => $page
            ->where('plugins.0.available', true)
            ->where('plugins.0.enabled', true)
        );
    });

    test('a Plugin taken off the allow-list stops running for Workspaces that enabled it', function () {
        config(['booksmart.plugins.saas_allowed' => ['fixture']]);
        $this->actingAs(User::factory()->create());
        $this->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);
        config(['booksmart.plugins.saas_allowed' => []]);

        Http::fake(['https://fixture.example/*' => fn () => Http::response('<p>Page.</p>', 200, ['Content-Type' => 'text/html'])]);
        $this->post(route('bookmarks.store'), ['url' => 'https://fixture.example/page']);

        expect(ReceivedEvents::$events)->toBe([]);
    });
});

test('the first-party import and social Plugins are enabled by default, others stay opt-in, and an Owner may disable them', function () {
    config(['queue.default' => 'database']);
    $this->actingAs(User::factory()->create());
    $import = fn () => $this->post(route('imports.store'), [
        'source' => 'import/netscape-html',
        'file' => UploadedFile::fake()->createWithContent('bookmarks.html', (string) file_get_contents(base_path('tests/Fixtures/imports/chrome-bookmarks.html'))),
    ]);

    // Saving a setting does not turn a default-on Plugin off.
    $this->put(route('plugins.settings.update', 'social'), ['settings' => ['instagram_access_token' => 'meta-token']])->assertSessionHasNoErrors();

    $enabled = collect($this->get(route('plugins.index'))->inertiaProps('plugins'))->pluck('enabled', 'id');
    expect($enabled->only(['import', 'social', 'export-markdown', 'fixture'])->all())
        ->toEqual(['import' => true, 'social' => true, 'export-markdown' => false, 'fixture' => false]);

    $import()->assertSessionHasNoErrors()->assertRedirect(route('bookmarks.index'));

    $this->put(route('plugins.enabled.update', 'import'), ['enabled' => false])->assertRedirect();

    $import()->assertSessionHasErrors('source');
});
