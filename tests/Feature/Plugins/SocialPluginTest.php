<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ApiTokens;
use Tests\Support\Imports;

/*
| The social Plugin (packages/plugin-social) reads X and Instagram posts
| from oEmbed (ADR-0010: no scraping) and Imports their data archives.
| oEmbed answers are recorded in tests/Fixtures/social.
*/

function socialFixture(string $name): string
{
    return base_path("tests/Fixtures/social/{$name}");
}

/**
 * @return array<string, mixed>
 */
function postDigest(): array
{
    return [
        'summary' => 'A short post.',
        'key_points' => ['A post'],
        'suggested_tags' => ['social'],
        'content_type' => 'post',
        'estimated_minutes' => 1,
    ];
}

function enableSocialPlugin(): void
{
    test()->put(route('plugins.enabled.update', 'social'), ['enabled' => true])->assertRedirect();
}

function captureShow(string $url): string
{
    return (string) test()->post(route('bookmarks.store'), ['url' => $url])->headers->get('Location');
}

beforeEach(function () {
    DigestAgent::fake(fn () => postDigest());
    $this->actingAs(User::factory()->create());
    enableSocialPlugin();
});

test('an X post is read from the public oEmbed endpoint and becomes Ready as a post', function () {
    Http::fake([
        'https://twitter.com/*' => Http::response('', 301, ['Location' => 'https://x.com/jack/status/20?s=20']),
        'https://x.com/*' => Http::response('', 200),
        'https://publish.x.com/oembed*' => fn () => Http::response((string) file_get_contents(socialFixture('x-oembed-jack-20.json')), 200, ['Content-Type' => 'application/json']),
    ]);

    $show = captureShow('https://twitter.com/jack/status/20?s=20');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.contentType', 'post')
        ->where('bookmark.title', 'just setting up my twttr')
        ->where('bookmark.author', 'jack')
        ->where('bookmark.publishedAt', '2006-03-21')
        ->where('bookmark.language', 'en')
        ->where('content', 'just setting up my twttr')
    );
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://publish.x.com/oembed')
        && $request['url'] === 'https://x.com/jack/status/20');
});

test('an X post that oEmbed does not share Fails with a reason suggesting the browser extension or archive Import', function () {
    Http::fake([
        'https://x.com/*' => Http::response('', 200),
        'https://publish.x.com/oembed*' => Http::response('<!DOCTYPE html><title>X / ?</title><h1>Nothing to see here</h1>', 404, ['Content-Type' => 'text/html']),
    ]);

    $show = captureShow('https://x.com/nasa/status/1');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'extracting')
        ->where('bookmark.processing.failureReason', 'X does not share this post publicly (it may be deleted, private or age-restricted). Save it with the Booksmart browser extension, or Import your X data archive.')
    );
});

test('without a Meta access token an Instagram post Fails with a reason suggesting the browser extension or archive Import', function () {
    Http::fake(['https://www.instagram.com/*' => Http::response('', 200)]);

    $show = captureShow('https://www.instagram.com/p/C0deAbC123x/?igsh=abc');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failedStep', 'extracting')
        ->where('bookmark.processing.failureReason', 'Instagram posts are read with a Meta access token, which this Workspace has not set (Settings → Plugins → X and Instagram posts). Save the post with the Booksmart browser extension, or Import your Instagram data archive.')
    );
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'graph.facebook.com'));
});

test("with the Workspace's Meta access token an Instagram post is read from oEmbed and becomes Ready as a post", function () {
    config(['booksmart-social.meta_graph_version' => 'v24.0']);
    Http::fake([
        'https://www.instagram.com/*' => Http::response('', 200),
        'https://graph.facebook.com/*/instagram_oembed*' => fn () => Http::response((string) file_get_contents(socialFixture('instagram-oembed-captioned.json')), 200, ['Content-Type' => 'application/json']),
    ]);
    $this->put(route('plugins.settings.update', 'social'), ['settings' => ['instagram_access_token' => '1234|client-token']])->assertSessionHasNoErrors();

    $show = captureShow('https://www.instagram.com/balcony.garden/reel/C0deAbC123x/?igsh=abc');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'ready')
        ->where('bookmark.contentType', 'post')
        ->where('bookmark.title', 'First tomatoes of the summer from the balcony garden.')
        ->where('bookmark.author', 'balcony.garden')
        ->where('content', "First tomatoes of the summer from the balcony garden.\nThree plants, one pot each, watered every evening. #gardening")
    );
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://graph.facebook.com/v24.0/instagram_oembed?')
        && $request['url'] === 'https://www.instagram.com/reel/C0deAbC123x/'
        && $request['access_token'] === '1234|client-token');
});

test('an Instagram post oEmbed refuses Fails without revealing the access token', function () {
    Http::fake([
        'https://www.instagram.com/*' => Http::response('', 200),
        'https://graph.facebook.com/*' => Http::response('{"error":{"message":"Invalid OAuth access token.","type":"OAuthException","code":190}}', 400, ['Content-Type' => 'application/json']),
    ]);
    $this->put(route('plugins.settings.update', 'social'), ['settings' => ['instagram_access_token' => '1234|very-secret-token']]);

    $page = $this->get(captureShow('https://www.instagram.com/p/C0deAbC123x/'));

    $page->assertInertia(fn (Assert $page) => $page
        ->where('bookmark.processing.state', 'failed')
        ->where('bookmark.processing.failureReason', 'Instagram does not share this post through oEmbed (it may be deleted, private, or have no caption), or refused the Meta access token. Save the post with the Booksmart browser extension.')
    );
    expect($page->getContent())->not->toContain('very-secret-token');
});

test('an Instagram post Captured by the browser extension is read from its Provided Content, without a token or a fetch', function () {
    Http::preventStrayRequests();
    Http::fake();
    $token = ApiTokens::for(User::query()->sole(), ['bookmarks:capture', 'bookmarks:read']);

    $id = ApiTokens::client($token)->postJson('/api/v1/bookmarks', [
        'url' => 'https://www.instagram.com/p/C0deAbC123x/',
        'provided_content' => '<!DOCTYPE html><html lang="it"><head>'
            .'<meta property="og:title" content="Balcony Garden on Instagram">'
            .'<meta property="og:description" content="Pomodori dal balcone, i primi dell&#039;estate.">'
            .'<meta property="og:image" content="https://cdn.example/tomatoes.jpg">'
            .'<script>window.stealCookies()</script></head><body><main>Log in to see more</main></body></html>',
    ])->assertCreated()->json('data.id');

    Http::assertNothingSent();
    ApiTokens::client($token)->getJson("/api/v1/bookmarks/{$id}")
        ->assertJsonPath('data.processing.state', 'ready')
        ->assertJsonPath('data.contentType', 'post')
        ->assertJsonPath('data.title', "Pomodori dal balcone, i primi dell'estate.")
        ->assertJsonPath('data.language', 'it')
        ->assertJsonPath('data.content', "Pomodori dal balcone, i primi dell'estate.");
});

function uploadArchiveFile(string $path, ?string $name = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name ?? basename($path), (string) file_get_contents($path));
}

/**
 * A ZIP of the fixture archive directory, laid out as the platform gives it.
 */
function archiveZip(string $directory, string $name): UploadedFile
{
    $root = socialFixture($directory);
    $path = (string) tempnam(sys_get_temp_dir(), 'archive');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $zip->addFile($file->getPathname(), substr($file->getPathname(), strlen($root) + 1));
    }

    $zip->addFromString('data/manifest.js', 'window.__THAR_CONFIG = {};');
    $zip->close();

    return uploadArchiveFile($path, $name);
}

/**
 * The URLs of the Workspace's Bookmarks once the queued Imports ran.
 *
 * @return list<string>
 */
function importedUrls(): array
{
    Imports::run();

    /** @var list<array{url: string}> $bookmarks */
    $bookmarks = test()->get(route('bookmarks.index'))->inertiaProps('bookmarks');
    $urls = array_column($bookmarks, 'url');
    sort($urls);

    return $urls;
}

describe('Import of data archives', function () {
    beforeEach(function () {
        // Processing is not under test unless a test runs the default queue.
        config(['queue.default' => 'database']);
        Http::fake(['https://x.com/*' => Http::response('', 200), 'https://www.instagram.com/*' => Http::response('', 200)]);
    });

    test("an X archive's liked and bookmarked posts are Imported once each", function () {
        $this->post(route('imports.store'), ['source' => 'social/x-archive', 'file' => archiveZip('x-archive', 'twitter-2026-12-01.zip')])
            ->assertRedirect(route('bookmarks.index'));

        expect(importedUrls())->toBe([
            'https://x.com/i/status/1801234567890123456',
            'https://x.com/i/status/1801234567890123457',
            'https://x.com/i/status/1801234567890123458',
            'https://x.com/i/status/20',
        ]);
    });

    test("an X archive's like.js alone is Imported", function () {
        $this->post(route('imports.store'), ['source' => 'social/x-archive', 'file' => uploadArchiveFile(socialFixture('x-archive/data/like.js'))])
            ->assertSessionHasNoErrors();

        expect(importedUrls())->toHaveCount(3);
    });

    test('a liked X post is read from the text in the archive, without asking oEmbed', function () {
        Http::preventStrayRequests();
        Http::fake();

        $this->post(route('imports.store'), ['source' => 'social/x-archive', 'file' => uploadArchiveFile(socialFixture('x-archive/data/like.js'))]);
        Imports::run();
        $this->artisan('queue:work', ['--queue' => 'default', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024])->assertSuccessful();

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '1801234567890123456'));

        /** @var list<array{id: string, url: string}> $bookmarks */
        $bookmarks = $this->get(route('bookmarks.index'))->inertiaProps('bookmarks');
        $liked = collect($bookmarks)->firstWhere('url', 'https://x.com/i/status/1801234567890123456');

        $this->get(route('bookmarks.show', $liked['id']))->assertInertia(fn (Assert $page) => $page
            ->where('bookmark.processing.state', 'ready')
            ->where('bookmark.contentType', 'post')
            ->where('bookmark.title', 'Planting tomatoes in pots: start them indoors & move them out after the last frost.')
            ->where('content', "Planting tomatoes in pots: start them indoors & move them out after the last frost.\nWater in the evening.")
        );
    });

    test('a file that is not an X archive is refused with its reason', function () {
        $this->post(route('imports.store'), ['source' => 'social/x-archive', 'file' => uploadArchiveFile(socialFixture('x-oembed-jack-20.json'))])
            ->assertSessionHasErrors(['file' => 'x-oembed-jack-20.json is not an X data archive (the .zip file X gave you, or its data/like.js or data/bookmark.js file).']);
    });

    test("an Instagram archive's saved and liked posts are Imported once each", function () {
        $this->post(route('imports.store'), ['source' => 'social/instagram-archive', 'file' => archiveZip('instagram-archive', 'instagram-balcony-2026-12-01.zip')])
            ->assertRedirect(route('bookmarks.index'));

        expect(importedUrls())->toBe([
            'https://www.instagram.com/p/C0deAbC123x/',
            'https://www.instagram.com/p/C2bikeLane7/',
            'https://www.instagram.com/reel/C1reelXyZ98/',
        ]);
    });

    test("an Instagram archive's saved_posts.json alone is Imported", function () {
        $this->post(route('imports.store'), [
            'source' => 'social/instagram-archive',
            'file' => uploadArchiveFile(socialFixture('instagram-archive/your_instagram_activity/saved/saved_posts.json')),
        ])->assertSessionHasNoErrors();

        expect(importedUrls())->toBe(['https://www.instagram.com/p/C0deAbC123x/', 'https://www.instagram.com/reel/C1reelXyZ98/']);
    });

    test('a file that is not an Instagram archive is refused with its reason', function () {
        $this->post(route('imports.store'), ['source' => 'social/instagram-archive', 'file' => uploadArchiveFile(socialFixture('x-archive/data/like.js'))])
            ->assertSessionHasErrors(['file' => 'like.js is not an Instagram data archive (the .zip file Instagram gave you in JSON format, or its saved_posts.json or liked_posts.json file).']);
    });
});
