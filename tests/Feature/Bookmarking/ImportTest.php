<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\WorkspaceFixture;

/*
| An Import reads an uploaded file through a BookmarkSource (here the
| fixture Plugin's "url-list") and Captures each entry.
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

    $this->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast.message', 'Import finished: 2 Captured, 1 already saved, 1 refused.')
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

test("an Import Captures into the Member's current Workspace only", function () {
    $other = WorkspaceFixture::create();
    $this->actingAs(User::factory()->create())->put(route('plugins.enabled.update', 'fixture'), ['enabled' => true]);

    $this->post(route('imports.store'), ['source' => 'fixture/url-list', 'file' => urlList('https://garden.example/roses')]);

    $this->actingAs($other->owner)->get(route('bookmarks.index'))->assertInertia(fn (Assert $page) => $page->has('bookmarks', 0));
});
