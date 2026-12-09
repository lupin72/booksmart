<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Imports;
use Tests\Support\WorkspaceFixture;

/*
| An Import reads an uploaded file through a BookmarkSource (here the
| fixture Plugin's "url-list") and Captures each entry, in the background:
| a batch of entries per job on the imports queue.
*/

function urlList(string ...$lines): UploadedFile
{
    return UploadedFile::fake()->createWithContent('saved.txt', implode("\n", ['# url list', ...$lines]));
}

beforeEach(function () {
    // Processing is not under test: imported Bookmarks stay Pending.
    config(['queue.default' => 'database']);
    Http::fake(['https://*.example/*' => Http::response('', 200)]);
});

test('a Member Imports a file through a Source: entries are Captured with their tags as User Tags, known URLs skipped', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);
    $this->post(route('bookmarks.store'), ['url' => 'https://known.example/already']);

    $this->post(route('imports.store'), [
        'source' => 'fixture/url-list',
        'file' => urlList(
            'https://garden.example/tomatoes #gardening #summer read',
            'https://known.example/already #ignored',
            'ftp://files.example/not-http',
            'https://garden.example/roses',
        ),
    ])->assertRedirect(route('bookmarks.index'));
    Imports::run();

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->where('imports.0.status', 'finished')
        ->where('imports.0.captured', 2)
        ->where('imports.0.alreadySaved', 1)
        ->where('imports.0.invalid', 1)
        ->has('bookmarks', 3)
        ->where('bookmarks.0.url', 'https://garden.example/roses')
        ->where('bookmarks.0.read', false)
        ->where('bookmarks.1.url', 'https://garden.example/tomatoes')
        ->where('bookmarks.1.tags', ['gardening', 'summer'])
        ->where('bookmarks.1.read', true)
        ->where('bookmarks.2.url', 'https://known.example/already')
        ->where('bookmarks.2.tags', [])
    );
});

test("the Import form offers the Sources of the Workspace's enabled Plugins only", function () {
    config(['booksmart.plugins.enabled_by_default' => []]);
    $this->actingAs(User::factory()->create());

    $this->post(route('imports.store'), ['source' => 'fixture/url-list', 'file' => urlList('https://garden.example/roses')])
        ->assertSessionHasErrors('source');

    $this->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->where('importSources', [['id' => 'fixture/url-list', 'name' => 'URL list (fixture)']])
    );
});

test('a file the Source cannot read is refused with its reason', function () {
    $this->actingAs(User::factory()->create())->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);

    $this->post(route('imports.store'), [
        'source' => 'fixture/url-list',
        'file' => UploadedFile::fake()->createWithContent('bookmarks.html', '<html></html>'),
    ])->assertSessionHasErrors(['file' => 'bookmarks.html is not a URL list.']);
});

test('an Import runs in the background, a batch at a time, and the Member follows its progress to a summary', function () {
    config(['booksmart.imports.batch_size' => 2]);
    $this->actingAs(User::factory()->create())->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);
    $this->post(route('bookmarks.store'), ['url' => 'https://known.example/already']);

    $this->post(route('imports.store'), [
        'source' => 'fixture/url-list',
        'file' => urlList(
            'https://garden.example/tomatoes',
            'https://known.example/already',
            'ftp://files.example/not-http',
            'https://garden.example/roses',
            'https://garden.example/lilies',
        ),
    ])->assertRedirect(route('bookmarks.index'));

    $progress = fn () => $this->get(route('bookmarks.index'))->inertiaProps('imports.0');

    expect($progress())->toMatchArray([
        'source' => 'URL list (fixture)', 'fileName' => 'saved.txt', 'status' => 'running',
        'total' => 5, 'processed' => 0, 'captured' => 0, 'alreadySaved' => 0, 'invalid' => 0,
    ]);

    Imports::run(jobs: 1);

    expect($progress())->toMatchArray(['status' => 'running', 'processed' => 2, 'captured' => 1, 'alreadySaved' => 1]);

    Imports::run();

    expect($progress())->toMatchArray([
        'status' => 'finished', 'total' => 5, 'processed' => 5, 'captured' => 3, 'alreadySaved' => 1, 'invalid' => 1, 'failureReason' => null,
    ]);
    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 4));
});

test('an Import stops with a reason when its Plugin is disabled before it ends', function () {
    config(['booksmart.imports.batch_size' => 1]);
    $this->actingAs(User::factory()->create())->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);
    $this->post(route('imports.store'), ['source' => 'fixture/url-list', 'file' => urlList('https://garden.example/roses', 'https://garden.example/lilies')]);
    Imports::run(jobs: 1);

    $this->put(route('plugins.enabled.update', 'fixture'), ['enabled' => false]);
    Imports::run();

    expect($this->get(route('bookmarks.index'))->inertiaProps('imports.0'))->toMatchArray([
        'status' => 'failed', 'processed' => 1, 'captured' => 1,
        'failureReason' => 'The Plugin offering this Source was disabled, so the Import stopped.',
    ]);
});

test('a Member cancels a running Import: what it Captured stays, the rest is not Captured', function () {
    $disk = Storage::fake('local');
    config(['booksmart.imports.batch_size' => 1]);
    $this->actingAs(User::factory()->create())->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);
    $this->post(route('imports.store'), ['source' => 'fixture/url-list', 'file' => urlList('https://garden.example/roses', 'https://garden.example/lilies')]);
    Imports::run(jobs: 1);
    $importId = $this->get(route('bookmarks.index'))->inertiaProps('imports.0.id');

    $this->post(route('imports.cancel', $importId))->assertRedirect(route('bookmarks.index'));
    Imports::run();

    expect($this->get(route('bookmarks.index'))->inertiaProps('imports.0'))->toMatchArray([
        'status' => 'cancelled', 'processed' => 1, 'captured' => 1, 'failureReason' => null,
    ])
        ->and($this->get(route('bookmarks.index'))->inertiaProps('bookmarks'))->toHaveCount(1)
        ->and($disk->allFiles('imports'))->toBe([]);
});

test("another Workspace's Import cannot be cancelled", function () {
    config(['booksmart.imports.batch_size' => 1]);
    $other = WorkspaceFixture::create();
    $this->actingAs($other->owner)->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);
    $this->post(route('imports.store'), ['source' => 'fixture/url-list', 'file' => urlList('https://garden.example/roses', 'https://garden.example/lilies')]);
    $importId = $this->get(route('bookmarks.index'))->inertiaProps('imports.0.id');

    $this->actingAs(User::factory()->create())->post(route('imports.cancel', $importId))->assertNotFound();

    Imports::run();
    expect($this->actingAs($other->owner)->get(route('bookmarks.index'))->inertiaProps('imports.0.status'))->toBe('finished');
});

test("an Import Captures into the Member's current Workspace only, and only its Members see it", function () {
    $other = WorkspaceFixture::create()->remember('elsewhere.txt', 'https://elsewhere.example/roses');
    $this->actingAs($other->owner)->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);
    $this->followingRedirects()->post(route('imports.store'), [
        'source' => 'fixture/url-list',
        'file' => UploadedFile::fake()->createWithContent('elsewhere.txt', "# url list\nhttps://elsewhere.example/roses"),
    ]);
    Imports::run();

    $this->actingAs(User::factory()->create());

    expect($this->get(route('bookmarks.index')))->toHideWorkspace($other);
});

test('the uploaded file is kept only until the Import ends, or until its Workspace is deleted', function () {
    $disk = Storage::fake('local');
    $this->actingAs(User::factory()->create())->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);

    $this->post(route('imports.store'), ['source' => 'fixture/url-list', 'file' => urlList('https://garden.example/roses')]);
    expect($disk->allFiles('imports'))->toHaveCount(1);

    Imports::run();
    expect($disk->allFiles('imports'))->toBe([]);

    $this->post(route('imports.store'), ['source' => 'fixture/url-list', 'file' => urlList('https://garden.example/lilies')]);
    $this->delete(route('workspace.destroy'), ['password' => 'password']);

    expect($disk->allFiles('imports'))->toBe([]);
});
