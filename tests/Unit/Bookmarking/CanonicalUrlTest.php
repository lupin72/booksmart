<?php

use App\Bookmarking\Domain\CanonicalUrl;
use App\Bookmarking\Domain\InvalidUrl;

test('a Canonical URL ignores what does not change the page', function (string $captured, string $canonical) {
    expect(CanonicalUrl::fromString($captured)->value)->toBe($canonical);
})->with([
    'fragment' => ['https://example.com/post#comments', 'https://example.com/post'],
    'scheme and host case' => ['HTTPS://Example.COM/Post', 'https://example.com/Post'],
    'default https port' => ['https://example.com:443/post', 'https://example.com/post'],
    'default http port' => ['http://example.com:80/post', 'http://example.com/post'],
    'non-default port kept' => ['https://example.com:8443/post', 'https://example.com:8443/post'],
    'empty path' => ['https://example.com', 'https://example.com/'],
    'utm parameters' => ['https://example.com/post?utm_source=x&utm_medium=y&utm_campaign=z', 'https://example.com/post'],
    'click ids' => ['https://example.com/post?fbclid=1&gclid=2&msclkid=3&igshid=4', 'https://example.com/post'],
    'tracking mixed with real parameters' => ['https://example.com/search?utm_source=x&q=php&page=2', 'https://example.com/search?page=2&q=php'],
    'parameter order' => ['https://example.com/list?b=2&a=1', 'https://example.com/list?a=1&b=2'],
    'empty query' => ['https://example.com/post?', 'https://example.com/post'],
    'surrounding whitespace' => ['  https://example.com/post  ', 'https://example.com/post'],
]);

test('the same page captured with different tracking gets the same Canonical URL', function () {
    $a = CanonicalUrl::fromString('https://Example.com/post?utm_source=newsletter#top');
    $b = CanonicalUrl::fromString('https://example.com:443/post?fbclid=abc');

    expect($a->equals($b))->toBeTrue();
});

test('different pages keep different Canonical URLs', function () {
    expect(CanonicalUrl::fromString('https://example.com/post?id=1')->equals(CanonicalUrl::fromString('https://example.com/post?id=2')))
        ->toBeFalse();
});

test('only absolute http and https URLs can be captured', function (string $url) {
    CanonicalUrl::fromString($url);
})->throws(InvalidUrl::class)->with([
    'ftp' => ['ftp://example.com/file'],
    'javascript' => ['javascript:alert(1)'],
    'file' => ['file:///etc/passwd'],
    'mailto' => ['mailto:someone@example.com'],
    'no scheme' => ['example.com/post'],
    'no host' => ['https:///post'],
    'not a URL' => ['not a url'],
    'empty' => [''],
    'credentials' => ['https://user:secret@example.com/'],
]);
