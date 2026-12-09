<?php

/*
 * Self-hosted behind a reverse proxy that terminates HTTPS (docs/self-hosting.md):
 * links and redirects must use the address people opened, not the proxy's.
 */

$forwardedHttps = [
    'X-Forwarded-For' => '203.0.113.9',
    'X-Forwarded-Proto' => 'https',
    'X-Forwarded-Host' => 'booksmart.example.com',
    'X-Forwarded-Port' => '443',
];

test('a trusted reverse proxy decides the scheme and host of redirects', function () use ($forwardedHttps) {
    config(['booksmart.trusted_proxies' => '*']);

    $this->get('/dashboard', $forwardedHttps)->assertRedirect('https://booksmart.example.com/login');
});

test('a proxy at a listed address is trusted', function () use ($forwardedHttps) {
    config(['booksmart.trusted_proxies' => '10.0.0.2, 127.0.0.1']);

    $this->get('/dashboard', $forwardedHttps)->assertRedirect('https://booksmart.example.com/login');
});

test('forwarded headers are ignored unless proxies are trusted', function () use ($forwardedHttps) {
    config(['booksmart.trusted_proxies' => null]);

    $location = $this->get('/dashboard', $forwardedHttps)->assertRedirect()->headers->get('Location');

    expect($location)
        ->toEndWith('/login')
        ->toStartWith('http://')
        ->not->toContain('booksmart.example.com');
});
