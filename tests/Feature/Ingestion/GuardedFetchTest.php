<?php

use App\Enrichment\Infrastructure\Ai\DigestAgent;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeDns;

beforeEach(function () {
    DigestAgent::fake()->preventStrayPrompts();
    $this->actingAs(User::factory()->create());
});

/**
 * Capture the URL (the queue is synchronous in tests) and return the Bookmark's Processing.
 *
 * @return array{state: string, failedStep: ?string, failureReason: ?string}
 */
function captureAndProcess(string $url): array
{
    $show = test()->post(route('bookmarks.store'), ['url' => $url])->assertSessionHasNoErrors()->headers->get('Location');

    $processing = null;
    test()->get((string) $show)->assertInertia(function (Assert $page) use (&$processing) {
        $processing = $page->toArray()['props']['bookmark']['processing'];
    });

    return $processing;
}

test('a host that resolves to a private, loopback, link-local or metadata address is never fetched', function (string $address) {
    FakeDns::point('intranet.example', $address);
    Http::fake();

    expect(captureAndProcess('https://intranet.example/admin'))->toBe([
        'state' => 'failed',
        'failedStep' => 'extracting',
        'failureReason' => 'The host intranet.example points to a private or reserved network address, which Booksmart does not fetch.',
    ]);

    Http::assertNothingSent();
})->with([
    'private 10/8' => ['10.0.0.5'],
    'private 192.168/16' => ['192.168.1.10'],
    'private 172.16/12' => ['172.20.0.3'],
    'loopback' => ['127.0.0.1'],
    'cloud metadata (link-local)' => ['169.254.169.254'],
    'unspecified' => ['0.0.0.0'],
    'IPv6 loopback' => ['::1'],
    'IPv6 unique local (AWS metadata)' => ['fd00:ec2::254'],
    'IPv6 link-local' => ['fe80::1'],
    'IPv4-mapped IPv6 loopback' => ['::ffff:127.0.0.1'],
]);

test('a host is refused when any of its addresses is private', function () {
    FakeDns::point('mixed.example', FakeDns::PUBLIC_ADDRESS, '10.1.2.3');
    Http::fake();

    expect(captureAndProcess('https://mixed.example/')['failedStep'])->toBe('extracting');

    Http::assertNothingSent();
});

test('a literal private address in the URL is never fetched', function (string $url) {
    Http::fake();

    $processing = captureAndProcess($url);

    expect($processing['state'])->toBe('failed')
        ->and($processing['failedStep'])->toBe('extracting')
        ->and($processing['failureReason'])->toContain('private or reserved network address');

    Http::assertNothingSent();
})->with([
    'loopback' => ['http://127.0.0.1:8080/'],
    'metadata' => ['http://169.254.169.254/latest/meta-data/'],
    'IPv6 loopback' => ['http://[::1]/'],
]);

test('a redirect to a private address is refused on that hop', function () {
    FakeDns::point('internal.example', '10.0.0.8');
    Http::fake([
        'https://public.example/*' => Http::response('', 302, ['Location' => 'http://internal.example/secrets']),
        'http://169.254.169.254/*' => Http::response('', 302, ['Location' => 'http://internal.example/secrets']),
    ]);

    expect(captureAndProcess('https://public.example/go'))->toMatchArray([
        'state' => 'failed',
        'failedStep' => 'extracting',
        'failureReason' => 'The host internal.example points to a private or reserved network address, which Booksmart does not fetch.',
    ]);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'internal.example'));
});

test('a redirect to a metadata address is refused on that hop', function () {
    Http::fake(['https://public.example/*' => Http::response('', 301, ['Location' => 'http://169.254.169.254/latest/meta-data/'])]);

    expect(captureAndProcess('https://public.example/go')['failureReason'])->toContain('169.254.169.254 points to a private or reserved network address');

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '169.254.169.254'));
});

test('redirects are capped', function () {
    config(['booksmart.fetch.max_redirects' => 3]);
    Http::fake(['https://loop.example/*' => fn (Request $request) => Http::response('', 302, [
        'Location' => 'https://loop.example/'.((int) basename($request->url()) + 1),
    ])]);

    expect(captureAndProcess('https://loop.example/0'))->toMatchArray([
        'state' => 'failed',
        'failedStep' => 'extracting',
        'failureReason' => 'The page redirected more than 3 times.',
    ]);
});

test('responses larger than the limit are refused', function (array $headers) {
    config(['booksmart.fetch.max_bytes' => 1024]);
    Http::fake(['https://big.example/*' => Http::response('<html><body><p>'.str_repeat('a', 4096).'</p></body></html>', 200, ['Content-Type' => 'text/html', ...$headers])]);

    expect(captureAndProcess('https://big.example/page'))->toMatchArray([
        'state' => 'failed',
        'failedStep' => 'extracting',
        'failureReason' => 'The page is larger than the 1 KB limit.',
    ]);
})->with([
    'declared by Content-Length' => [['Content-Length' => '5000']],
    'found while reading' => [[]],
]);

test('a server that does not answer in time fails Extraction', function () {
    Http::fake(['https://slow.example/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);

    expect(captureAndProcess('https://slow.example/page'))->toBe([
        'state' => 'failed',
        'failedStep' => 'extracting',
        'failureReason' => 'The page could not be reached in time.',
    ]);
});

test('an error status fails Extraction with the status', function () {
    Http::fake(['https://gone.example/*' => Http::response('Not here', 404)]);

    expect(captureAndProcess('https://gone.example/page')['failureReason'])->toBe('The page answered with HTTP status 404.');
});

test('an address that is not a web page fails Extraction', function () {
    Http::fake(['https://files.example/*' => Http::response('%PDF-1.7', 200, ['Content-Type' => 'application/zip'])]);

    expect(captureAndProcess('https://files.example/archive.zip')['failureReason'])->toBe('The address is not a web page (it serves application/zip).');
});
