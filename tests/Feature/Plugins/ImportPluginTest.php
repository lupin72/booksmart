<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\Support\Imports;

/*
| The import Plugin (packages/plugin-import) reads browser bookmark exports
| (Netscape HTML) and Pocket exports. Tests upload recorded export files
| from tests/Fixtures/imports through the Import route.
*/

function importFixture(string $name): string
{
    return base_path("tests/Fixtures/imports/{$name}");
}

function uploadExport(string $path, ?string $name = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name ?? basename($path), (string) file_get_contents($path));
}

/**
 * The Workspace's Bookmarks as URL => [User Tags, read], once the Imports ran.
 *
 * @return array<string, array{tags: list<string>, read: bool}>
 */
function importedBookmarks(): array
{
    Imports::run();

    /** @var list<array{url: string, tags: list<string>, read: bool}> $bookmarks */
    $bookmarks = test()->get(route('bookmarks.index'))->inertiaProps('bookmarks');

    $byUrl = [];

    foreach ($bookmarks as $bookmark) {
        $byUrl[$bookmark['url']] = ['tags' => $bookmark['tags'], 'read' => $bookmark['read']];
    }

    ksort($byUrl);

    return $byUrl;
}

beforeEach(function () {
    // Processing is not under test: imported Bookmarks stay Pending.
    config(['queue.default' => 'database']);
    Http::fake(['https://*.example/*' => Http::response('', 200)]);

    $this->actingAs(User::factory()->create());
    $this->put(route('plugins.enabled.update', 'import'), ['enabled' => true])->assertRedirect();
    $this->post(route('bookmarks.store'), ['url' => 'https://known.example/already']);
});

test('a Chrome bookmarks export is Imported with its folders as User Tags', function () {
    $this->post(route('imports.store'), [
        'source' => 'import/netscape-html',
        'file' => uploadExport(importFixture('chrome-bookmarks.html')),
    ])->assertRedirect(route('bookmarks.index'));

    expect(importedBookmarks())->toBe([
        'https://garden.example/tomatoes' => ['tags' => [], 'read' => false],
        'https://kitchen.example/bread' => ['tags' => ['cooking'], 'read' => false],
        'https://kitchen.example/risotto' => ['tags' => ['cooking', 'italian recipes'], 'read' => false],
        'https://known.example/already' => ['tags' => [], 'read' => false],
    ]);
});

test('a Firefox bookmarks export is Imported with its tags as User Tags', function () {
    $this->post(route('imports.store'), [
        'source' => 'import/netscape-html',
        'file' => uploadExport(importFixture('firefox-bookmarks.html')),
    ])->assertRedirect(route('bookmarks.index'));

    expect(importedBookmarks())->toBe([
        'https://docs.example/php' => ['tags' => ['php'], 'read' => false],
        'https://garden.example/roses' => ['tags' => [], 'read' => false],
        'https://known.example/already' => ['tags' => [], 'read' => false],
        'https://news.example/story' => ['tags' => ['long read', 'news'], 'read' => false],
    ]);
});

/**
 * A Pocket export ZIP holding the recorded CSV parts.
 */
function pocketZip(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'pocket');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach (['part_000000.csv', 'part_000001.csv'] as $part) {
        $zip->addFile(importFixture("pocket/{$part}"), "pocket/{$part}");
    }

    $zip->close();

    return uploadExport($path, 'pocket.zip');
}

test('a Pocket export ZIP is Imported with its tags and read state', function () {
    $this->post(route('imports.store'), ['source' => 'import/pocket', 'file' => pocketZip()])
        ->assertRedirect(route('bookmarks.index'));

    expect(importedBookmarks())->toBe([
        'https://garden.example/roses' => ['tags' => ['gardening'], 'read' => true],
        'https://garden.example/tomatoes' => ['tags' => ['gardening', 'summer'], 'read' => false],
        'https://kitchen.example/bread' => ['tags' => ['cooking'], 'read' => true],
        'https://known.example/already' => ['tags' => [], 'read' => false],
    ]);
});

test('one CSV file of a Pocket export is Imported', function () {
    $this->post(route('imports.store'), ['source' => 'import/pocket', 'file' => uploadExport(importFixture('pocket/part_000000.csv'))]);

    expect(importedBookmarks())->toHaveKeys(['https://garden.example/tomatoes', 'https://kitchen.example/bread'])
        ->and(importedBookmarks()['https://kitchen.example/bread'])->toBe(['tags' => ['cooking'], 'read' => true]);
});

test('an older Pocket HTML export is Imported with its Read Archive marked read', function () {
    $this->post(route('imports.store'), ['source' => 'import/pocket', 'file' => uploadExport(importFixture('pocket-ril_export.html'))]);

    expect(importedBookmarks())->toBe([
        'https://garden.example/tomatoes' => ['tags' => ['gardening', 'summer'], 'read' => false],
        'https://kitchen.example/bread' => ['tags' => ['cooking'], 'read' => true],
        'https://known.example/already' => ['tags' => [], 'read' => false],
    ]);
});

test('a file that is not a Pocket export is refused with its reason', function () {
    $this->post(route('imports.store'), ['source' => 'import/pocket', 'file' => uploadExport(importFixture('chrome-bookmarks.html'))])
        ->assertSessionHasErrors(['file' => 'chrome-bookmarks.html is not a Pocket export (the .zip file Pocket gave you, one of its .csv files, or ril_export.html).']);
});

test('a file that is not a bookmarks export is refused with its reason', function () {
    $this->post(route('imports.store'), [
        'source' => 'import/netscape-html',
        'file' => uploadExport(importFixture('pocket-ril_export.html')),
    ])->assertSessionHasErrors(['file' => 'pocket-ril_export.html is not a browser bookmarks export (an HTML file starting with <!DOCTYPE NETSCAPE-Bookmark-file-1>).']);
});
