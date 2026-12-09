<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\ArticlePage;
use Tests\Support\WorkspaceFixture;

/*
| The export-markdown Plugin (packages/plugin-export-markdown) keeps its own
| copy of each Ready Bookmark from the public events and lets Owners
| download the Workspace as a zip of Markdown files for an Obsidian vault.
| Driven through Capture, the Bookmark routes and the download route only.
*/

const EXPORT_URL = 'https://journal.example/slow-web';

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function exportDigest(array $overrides = []): array
{
    return [
        'summary' => 'Lighter pages respect the reader.',
        'key_points' => ['Ship less JavaScript', 'Cache what you can'],
        'suggested_tags' => ['web performance', 'css'],
        'content_type' => 'article',
        'estimated_minutes' => 4,
        ...$overrides,
    ];
}

function enableExportPlugin(): void
{
    test()->put(route('plugins.enabled.update', 'export-markdown'), ['enabled' => true])->assertRedirect();
}

/**
 * Captures EXPORT_URL (or $url) to Ready; returns the Bookmark id.
 */
function captureForExport(string $title = 'The Slow Web', string $url = EXPORT_URL): string
{
    $show = ArticlePage::capture($url, $title, ArticlePage::readableParagraphs('Pages got heavy.'));

    return basename($show);
}

/**
 * Downloads the export and returns its files: name => contents.
 *
 * @return array<string, string>
 */
function downloadExport(): array
{
    $response = test()->get(route('plugins.exports.download', ['export-markdown', 'obsidian']));
    $response->assertOk()->assertDownload();

    return exportedFiles($response);
}

/**
 * @return array<string, string>
 */
function exportedFiles(TestResponse $response): array
{
    $download = $response->baseResponse;
    assert($download instanceof BinaryFileResponse);

    $zip = new ZipArchive;
    expect($zip->open($download->getFile()->getPathname()))->toBeTrue();

    $files = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $files[$name] = (string) $zip->getFromName($name);
    }

    $zip->close();
    ksort($files);

    return $files;
}

/**
 * The export-markdown Plugin as the Plugins settings page shows it.
 *
 * @return array<string, mixed>
 */
function exportPluginOnPage(): array
{
    $plugins = [];
    test()->get(route('plugins.index'))->assertInertia(function (Assert $page) use (&$plugins) {
        $plugins = $page->toArray()['props']['plugins'];
    });

    return collect($plugins)->firstWhere('id', 'export-markdown');
}

/**
 * @return array{0: array<string, mixed>, 1: string} the frontmatter (parsed as YAML) and the body
 */
function splitMarkdown(string $markdown): array
{
    expect($markdown)->toStartWith("---\n");
    [, $yaml, $body] = explode("---\n", $markdown, 3);

    /** @var array<string, mixed> $frontmatter */
    $frontmatter = Yaml::parse($yaml, Yaml::PARSE_DATETIME);

    return [$frontmatter, $body];
}

test('Bookmarks that were Ready before the Plugin was enabled are in the export too', function () {
    DigestAgent::fake([exportDigest()]);
    $this->actingAs(User::factory()->create());
    $earlier = captureForExport('Saved before');
    $this->put(route('bookmarks.note.update', $earlier), ['note' => 'Written before the export existed.']);

    enableExportPlugin();

    $files = downloadExport();
    expect($files)->toHaveCount(1)
        ->and(array_key_first($files))->toStartWith('saved-before-')
        ->and(array_values($files)[0])->toContain('Written before the export existed.');
});

test('an Owner downloads the Ready Bookmarks as Markdown files with frontmatter, Digest and Note', function () {
    DigestAgent::fake([exportDigest()]);
    $this->actingAs(User::factory()->create());
    enableExportPlugin();

    $bookmarkId = captureForExport();
    $this->put(route('bookmarks.note.update', $bookmarkId), ['note' => 'Read again before the talk.']);

    $files = downloadExport();

    expect($files)->toHaveCount(1);
    $name = array_key_first($files);
    expect($name)->toMatch('/^the-slow-web-[0-9a-f]{8}\.md$/');

    [$frontmatter, $body] = splitMarkdown($files[$name]);

    expect($frontmatter)->toMatchArray([
        'title' => 'The Slow Web',
        'url' => EXPORT_URL,
        'type' => 'article',
        'tags' => ['css', 'web-performance'],
        'reading_minutes' => 4,
        'booksmart_id' => $bookmarkId,
    ])->and($frontmatter['captured'])->toBeInstanceOf(DateTimeInterface::class)
        ->and($frontmatter['captured']->format('Y-m-d'))->toBe(now()->toDateString());

    expect($body)
        ->toContain("# The Slow Web\n")
        ->toContain("Lighter pages respect the reader.\n")
        ->toContain("## Key points\n\n- Ship less JavaScript\n- Cache what you can\n")
        ->toContain("## Note\n\nRead again before the talk.\n");
});

test("the export holds only the current Workspace's Bookmarks", function () {
    DigestAgent::fake([exportDigest(['summary' => 'Secret plans for the launch.']), exportDigest()]);
    $bob = User::factory()->create();
    $this->actingAs($bob);
    enableExportPlugin();
    captureForExport('Secret Launch Plans', 'https://secret.example/launch');
    $other = WorkspaceFixture::personalOf($bob)->remember('Secret Launch Plans', 'https://secret.example/launch', 'Secret plans for the launch.');

    $this->actingAs(User::factory()->create());
    enableExportPlugin();
    captureForExport();

    $files = downloadExport();

    expect($files)->toHaveCount(1)
        ->and(implode("\n", $files))->toHideWorkspace($other);
});

test('the export is offered only while the Plugin is enabled, on the Plugins page', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('plugins.exports.download', ['export-markdown', 'obsidian']))->assertNotFound();
    expect(exportPluginOnPage()['exports'])->toBe([]);

    enableExportPlugin();

    $this->get(route('plugins.exports.download', ['export-markdown', 'unknown']))->assertNotFound();
    expect(exportPluginOnPage()['exports'])->toBe([[
        'name' => 'Obsidian vault (Markdown)',
        'url' => route('plugins.exports.download', ['export-markdown', 'obsidian']),
    ]]);
    expect(downloadExport())->toBe([]);
});

test('frontmatter is valid YAML with Custom Fields, and tags are Obsidian tags', function () {
    DigestAgent::fake([exportDigest([
        'suggested_tags' => ['machine learning', 'c++', '2024', 'ai/llm'],
        'custom_fields' => ['verdict' => 'Worth it: "yes" #1', 'action_items' => ['Profile: first', 'Then cut']],
    ])]);
    $this->actingAs(User::factory()->create());
    enableExportPlugin();
    $this->put(route('templates.update', 'article'), [
        'instructions' => 'Write for a busy engineer.',
        'customFields' => [
            ['name' => 'Verdict', 'type' => 'text', 'description' => ''],
            ['name' => 'Action items', 'type' => 'list', 'description' => ''],
        ],
    ])->assertRedirect();

    captureForExport('Fearless "Rust" #1');

    [$frontmatter, $body] = splitMarkdown(array_values(downloadExport())[0]);

    expect($frontmatter)->toMatchArray([
        'title' => 'Fearless "Rust" #1',
        'tags' => ['tag-2024', 'ai/llm', 'c', 'machine-learning'],
        'Verdict' => 'Worth it: "yes" #1',
        'Action items' => ['Profile: first', 'Then cut'],
    ])->and($body)->toContain('# Fearless "Rust" #1');
});

test('re-exporting after Note, tag and Reprocess changes updates the files and keeps their names', function () {
    DigestAgent::fake([
        exportDigest(),
        exportDigest(['summary' => 'Another read.']),
        exportDigest(['summary' => 'Pages should weigh less.', 'suggested_tags' => ['css']]),
    ]);
    $this->actingAs(User::factory()->create());
    enableExportPlugin();
    $title = 'The Slow Web';
    Http::fake([EXPORT_URL => function () use (&$title) {
        return Http::response('<!doctype html><html lang="en"><head><title>'.$title.'</title></head><body><article><h1>'.$title.'</h1><p>'
            .implode('</p><p>', ArticlePage::readableParagraphs('Pages got heavy.')).'</p></article></body></html>', 200, ['Content-Type' => 'text/html']);
    }]);
    $bookmarkId = basename((string) $this->post(route('bookmarks.store'), ['url' => EXPORT_URL])->headers->get('Location'));
    $otherId = captureForExport('Another Read', 'https://journal.example/another');

    $before = downloadExport();
    expect($before)->toHaveCount(2);

    $this->put(route('bookmarks.note.update', $bookmarkId), ['note' => 'Changed my mind.']);
    $this->post(route('bookmarks.tags.store', $bookmarkId), ['tag' => 'Reading List']);
    $this->delete(route('bookmarks.tags.destroy', [$bookmarkId, 'web performance']));
    $title = 'The Slow Web, Revisited';
    $this->post(route('bookmarks.reprocess', $bookmarkId));
    $this->delete(route('bookmarks.destroy', $otherId));

    $after = downloadExport();

    $name = array_key_first(array_filter($before, fn (string $markdown) => str_contains($markdown, $bookmarkId)));
    expect(array_keys($after))->toBe([$name]);

    [$frontmatter, $body] = splitMarkdown($after[$name]);

    expect($frontmatter['title'])->toBe('The Slow Web, Revisited')
        ->and($frontmatter['tags'])->toBe(['css', 'reading-list'])
        ->and($body)->toContain('Pages should weigh less.')
        ->toContain("## Note\n\nChanged my mind.\n")
        ->not->toContain('Lighter pages respect the reader.');
});

test('a Bookmark that is not Ready is not exported', function () {
    DigestAgent::fake([exportDigest()]);
    $this->actingAs(User::factory()->create());
    enableExportPlugin();
    captureForExport();

    Http::fake(['https://journal.example/gone' => Http::response('Gone', 410)]);
    $this->post(route('bookmarks.store'), ['url' => 'https://journal.example/gone']);

    expect(downloadExport())->toHaveCount(1);
});
